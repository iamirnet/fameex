<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * What the two FameEX sections share: the X-CH-SIGN signature, the headers
 * the exchange asks for, and its return-code table read into the response.
 * Hosts, the proxy, the timeouts, the clock offset, the transport and the
 * response shape come from iAmirNet\Exchange\HttpConnector.
 */

namespace iAmirNet\FameEX;

use iAmirNet\Curl\iCurl;
use iAmirNet\Exchange\HttpConnector;
use iAmirNet\Exchange\Response;
use iAmirNet\FameEX\Exceptions\FameEXException;

abstract class Client extends HttpConnector
{
    /**
     * The authentication types, as the FameEX documentation names them.
     */
    const AUTH_TRADE = 'TRADE';
    const AUTH_USER_DATA = 'USER_DATA';
    const AUTH_USER_STREAM = 'USER_STREAM';
    const AUTH_MARKET_DATA = 'MARKET_DATA';

    const EXCHANGE = 'fameex';
    const EXCEPTION = FameEXException::class;

    /**
     * @var string The User-Agent of every request.
     */
    public $agent = 'iAmirNet/FameEX-PHP-SDK';

    /**
     * @var string|null The string that was signed for the last call, which
     *                  the FAQ asks you to compare when a signature is
     *                  refused.
     */
    public $last_payload = null;

    /**
     * Tells whether an authentication type needs a signature.
     *
     * @param string $auth One of the AUTH_* types.
     * @return bool
     */
    public static function signs(string $auth): bool
    {
        return in_array($auth, [static::AUTH_TRADE, static::AUTH_USER_DATA, static::AUTH_SIGNED], true);
    }

    /**
     * Builds the X-CH-SIGN of a request.
     *
     * The signed string is timestamp + METHOD + requestPath + body, where
     * requestPath keeps its leading slash and its query string, and body is
     * the exact JSON that is sent (empty on GET).
     *
     * @param int|string $timestamp The value of X-CH-TS.
     * @param string $method The HTTP method, uppercase.
     * @param string $path The request path, with query string.
     * @param string $body The request body, or an empty string.
     * @return string The HMAC SHA256 hex digest.
     */
    public function sign($timestamp, string $method, string $path, string $body = ''): string
    {
        return hash_hmac('sha256', $this->payload($timestamp, $method, $path, $body), (string)$this->secret);
    }

    /**
     * Builds the string a request signs.
     *
     * @param int|string $timestamp The value of X-CH-TS.
     * @param string $method The HTTP method.
     * @param string $path The request path, with query string.
     * @param string $body The request body, or an empty string.
     * @return string
     */
    public function payload($timestamp, string $method, string $path, string $body = ''): string
    {
        return $timestamp . strtoupper($method) . $path . $body;
    }

    /**
     * Builds the path, the body and the headers of a request.
     *
     * @param string $method The HTTP method, uppercase.
     * @param string $path The endpoint path.
     * @param array $params Query parameters.
     * @param mixed $data The request body.
     * @param string $auth One of the AUTH_* types.
     * @param array $headers Extra headers.
     * @return array
     */
    protected function prepare(string $method, string $path, array $params, $data, string $auth, array $headers): array
    {
        $signed = static::signs($auth);
        if ($signed && $this->recv_window) {
            if ($method === 'GET' || $data === null) {
                if (!isset($params['recvWindow'])) $params['recvWindow'] = (int)$this->recv_window;
            } elseif (is_array($data) && !isset($data['recvWindow'])) {
                $data['recvWindow'] = (int)$this->recv_window;
            }
        }

        $request_path = $path . $this->query($params);
        $body = $method === 'GET' ? '' : $this->body($data);
        $timestamp = $this->timestamp();

        $all = ['Content-Type' => 'application/json', 'User-Agent' => $this->agent];
        if ($auth !== static::AUTH_NONE) {
            $all['X-CH-APIKEY'] = $this->key;
            $all['X-CH-TS'] = $timestamp;
        }
        if ($signed) {
            $this->last_payload = $this->payload($timestamp, $method, $request_path, $body);
            $all['X-CH-SIGN'] = $this->sign($timestamp, $method, $request_path, $body);
        }

        return ['path' => $request_path, 'body' => $body, 'headers' => array_merge($all, $headers)];
    }

    /**
     * Says what a request needs and does not have.
     *
     * @param string $auth One of the AUTH_* types.
     * @return array|null [code, message] or null when the call can be made.
     */
    protected function missing(string $auth)
    {
        if ($auth === static::AUTH_NONE)
            return null;
        if (!$this->key)
            return [-1002, Codes::message(-1002)];
        if (static::signs($auth) && !$this->secret)
            return [-1022, 'The request requires an API secret to sign with.'];
        return null;
    }

    /**
     * Reads a FameEX answer.
     *
     * An error payload is {"code": -1121, "msg": "..."}; a success is the
     * payload itself, sometimes wrapped in code/msg/data as the spot ticker
     * does. HTTP 504 and the 5XX family are reported as unknown, not as
     * failed: the request may well have been executed.
     *
     * @param array $result The iCurl result.
     * @return array
     */
    protected function normalize(array $result): array
    {
        $http = static::http_of($result);
        $payload = isset($result['response']) ? $result['response'] : null;
        if (is_string($payload))
            $payload = iCurl::json_decode($payload);

        $code = is_array($payload) && isset($payload['code']) ? $payload['code'] : null;
        $failed_code = $code !== null && !in_array((string)$code, ['0', '200'], true);
        $message = null;
        if (is_array($payload))
            foreach (['msg', 'message', 'error'] as $index)
                if (!empty($payload[$index]) && is_string($payload[$index])) {
                    $message = $payload[$index];
                    break;
                }
        if ($failed_code && !$message)
            $message = Codes::message($code);

        $transport = !(bool)(isset($result['status']) ? $result['status'] : false);
        $status = !$transport && !$failed_code;
        $data = $payload;
        if (is_array($payload) && array_key_exists('data', $payload) && $code !== null)
            $data = $payload['data'];

        return Response::make([
            'status' => $status,
            'exchange' => static::EXCHANGE,
            'section' => static::SECTION,
            'http' => $http,
            'code' => $code,
            'tag' => $failed_code ? Codes::tag($code) : null,
            'cause' => $failed_code ? Codes::cause($code) : null,
            'message' => $status ? null : ($message ?: (isset($result['message']) && $result['message'] ? $result['message'] : null)),
            'data' => $status ? $data : null,
            'error' => $status ? null : $payload,
            'rate_limited' => Response::is_rate_limited($http) || ($failed_code && Codes::is_rate_limited($code)),
            'banned' => $http === 418,
            'unknown' => Response::is_unknown($http) || ($failed_code && Codes::is_unknown_state($code)),
            'auth_failed' => $failed_code && Codes::is_auth_failed($code),
            'time' => isset($result['executed_time']) ? $result['executed_time'] : null,
            'raw' => $result,
        ]);
    }

    /**
     * A GET request.
     *
     * @param string $path The endpoint path.
     * @param array $params Query parameters.
     * @param string $auth One of the AUTH_* types.
     * @param array $options Extra cURL options.
     * @return array
     */
    public function get(string $path, array $params = [], string $auth = self::AUTH_NONE, array $options = []): array
    {
        return $this->request('GET', $path, $params, null, $auth, [], $options);
    }

    /**
     * A POST request. FameEX reads POST parameters from the body.
     *
     * @param string $path The endpoint path.
     * @param mixed $data The request body.
     * @param string $auth One of the AUTH_* types.
     * @param array $params Query parameters, which POST endpoints rarely use.
     * @param array $options Extra cURL options.
     * @return array
     */
    public function post(string $path, $data = null, string $auth = self::AUTH_TRADE, array $params = [], array $options = []): array
    {
        return $this->request('POST', $path, $params, $data, $auth, [], $options);
    }
}
