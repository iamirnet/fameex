<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The shared half of the FameEX OpenAPI: hosts, the X-CH-SIGN signature,
 * the request itself (through iAmirNet\Curl) and one normalized response
 * shape. Spot and Futures only declare endpoints on top of this.
 */

namespace iAmirNet\FameEX;

use iAmirNet\Curl\iCurl;
use iAmirNet\FameEX\Exceptions\FameEXException;

abstract class Client
{
    /**
     * Authentication types, as the documentation names them.
     */
    const AUTH_NONE = 'NONE';
    const AUTH_TRADE = 'TRADE';
    const AUTH_USER_DATA = 'USER_DATA';
    const AUTH_USER_STREAM = 'USER_STREAM';
    const AUTH_MARKET_DATA = 'MARKET_DATA';

    /**
     * The hosts of the section; set by Spot and Futures.
     */
    const HOST = '';
    const HOST_BACKUP = '';

    /**
     * Endpoints every section has.
     */
    const PATH_PING = '';
    const PATH_TIME = '';

    /**
     * @var string|null The API key, needed by TRADE and USER_DATA endpoints.
     */
    public $key = null;

    /**
     * @var string|null The API secret, used as the HMAC SHA256 key.
     */
    public $secret = null;

    /**
     * @var string The host requests go to.
     */
    public $host = '';

    /**
     * @var string The host used when the primary one cannot be reached.
     */
    public $backup = '';

    /**
     * @var string The scheme of the base url. All FameEX endpoints are https.
     */
    public $scheme = 'https';

    /**
     * @var bool Whether a transport failure is retried once on the backup host.
     */
    public $fallback = true;

    /**
     * @var int|null The receive window in milliseconds. The server rejects a
     *               request whose X-CH-TS is older than 5000 ms; this widens
     *               or narrows that window. Over 5 seconds is discouraged.
     */
    public $recv_window = null;

    /**
     * @var int How long a request may take, in seconds.
     */
    public $timeout = 20;

    /**
     * @var int How long the connection may take to open, in seconds.
     */
    public $connect_timeout = 10;

    /**
     * @var int The difference between the server clock and the local one, in
     *          milliseconds, as sync() measured it.
     */
    public $offset = 0;

    /**
     * @var bool Whether a failed call throws FameEXException instead of
     *           returning a response with status false.
     */
    public $throw = false;

    /**
     * @var string|null A proxy url, e.g. 'socks5://127.0.0.1:9050'.
     */
    public $proxy = null;

    /**
     * @var string The User-Agent of every request.
     */
    public $agent = 'iAmirNet/FameEX-PHP-SDK';

    /**
     * @var array Extra cURL options merged into every request.
     */
    public $options = [];

    /**
     * @var array|null The raw iCurl result of the last call, for debugging.
     */
    public $last = null;

    /**
     * @var string|null The string that was signed for the last call.
     */
    public $last_payload = null;

    /**
     * @param string|null $key The API key.
     * @param string|null $secret The API secret.
     * @param array $config Any public property of this class, by name.
     */
    public function __construct($key = null, $secret = null, array $config = [])
    {
        $this->key = $key;
        $this->secret = $secret;
        $this->host = static::HOST;
        $this->backup = static::HOST_BACKUP;
        foreach ($config as $index => $value)
            if (property_exists($this, $index))
                $this->{$index} = $value;
    }

    /**
     * @param string|null $key The API key.
     * @param string|null $secret The API secret.
     * @param array $config Any public property of this class, by name.
     * @return static
     */
    public static function init($key = null, $secret = null, array $config = [])
    {
        return new static($key, $secret, $config);
    }

    /**
     * Switches the client to the backup host of its section.
     *
     * @return $this
     */
    public function on_backup()
    {
        if ($this->backup) {
            $host = $this->host;
            $this->host = $this->backup;
            $this->backup = $host;
        }
        return $this;
    }

    /**
     * The current timestamp in milliseconds, corrected by the offset sync()
     * measured, which is what X-CH-TS carries and what the signature signs.
     *
     * @return int
     */
    public function timestamp(): int
    {
        return (int)round(microtime(true) * 1000) + (int)$this->offset;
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
     * Builds the string a request signs, which is what the FAQ asks you to
     * print when a signature is refused.
     *
     * @param int|string $timestamp The value of X-CH-TS.
     * @param string $method The HTTP method, uppercase.
     * @param string $path The request path, with query string.
     * @param string $body The request body, or an empty string.
     * @return string
     */
    public function payload($timestamp, string $method, string $path, string $body = ''): string
    {
        return $timestamp . strtoupper($method) . $path . $body;
    }

    /**
     * Builds the query string of a request the way the signature needs it:
     * the same string that is appended to the url, with empty parameters
     * dropped and booleans sent as true/false rather than 1/0.
     *
     * @param array $params The query parameters.
     * @return string The query string, with its leading '?', or an empty string.
     */
    public function query(array $params = []): string
    {
        $clean = [];
        foreach ($params as $index => $value) {
            if ($value === null || $value === '')
                continue;
            $clean[$index] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }
        return count($clean) ? '?' . http_build_query($clean, '', '&') : '';
    }

    /**
     * Encodes a request body. Slashes are kept unescaped so that the string
     * which is signed is byte for byte the string that is sent.
     *
     * @param mixed $data An array, an object, or an already encoded string.
     * @return string
     */
    public function body($data): string
    {
        if ($data === null)
            return '';
        if (is_string($data))
            return $data;
        return (string)json_encode($data, JSON_UNESCAPED_SLASHES);
    }

    /**
     * Sends a request to the section's host.
     *
     * @param string $method The HTTP method.
     * @param string $path The endpoint path, starting with a slash.
     * @param array $params Query parameters.
     * @param mixed $data The request body: an array, or an encoded string.
     * @param string $auth One of the AUTH_* types.
     * @param array $headers Extra headers, which override the built ones.
     * @param array $options Extra cURL options for this call only.
     * @param string|null $host The host to use, for the backup retry.
     * @return array The normalized response.
     */
    public function request(string $method, string $path, array $params = [], $data = null, string $auth = self::AUTH_NONE, array $headers = [], array $options = [], $host = null): array
    {
        $method = strtoupper($method);
        $signed = in_array($auth, [static::AUTH_TRADE, static::AUTH_USER_DATA], true);
        $identified = $signed || in_array($auth, [static::AUTH_USER_STREAM, static::AUTH_MARKET_DATA], true);

        if ($identified && !$this->key)
            return $this->failure(-1002, 'The request requires an API key.');
        if ($signed && !$this->secret)
            return $this->failure(-1022, 'The request requires an API secret to sign with.');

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
        if ($identified) {
            $all['X-CH-APIKEY'] = $this->key;
            $all['X-CH-TS'] = $timestamp;
        }
        if ($signed) {
            $this->last_payload = $this->payload($timestamp, $method, $request_path, $body);
            $all['X-CH-SIGN'] = $this->sign($timestamp, $method, $request_path, $body);
        }
        $all = array_merge($all, $headers);

        $base = $this->scheme . '://' . ($host ?: $this->host);
        $result = iCurl::request($base, $request_path, [], $body === '' ? null : $body, $all, $method, $this->curl($options));
        $this->last = $result;

        $response = $this->normalize($result);
        if (!$response['status'] && $host === null && $this->fallback && $this->backup && $this->unreachable($result))
            return $this->request($method, $path, $params, $data, $auth, $headers, $options, $this->backup);

        if (!$response['status'] && $this->throw)
            throw FameEXException::of($response);
        return $response;
    }

    /**
     * A GET request.
     *
     * @param string $path The endpoint path.
     * @param array $params Query parameters.
     * @param string $auth One of the AUTH_* types.
     * @param array $options Extra cURL options.
     * @return array The normalized response.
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
     * @return array The normalized response.
     */
    public function post(string $path, $data = null, string $auth = self::AUTH_TRADE, array $params = [], array $options = []): array
    {
        return $this->request('POST', $path, $params, $data, $auth, [], $options);
    }

    /**
     * The cURL options of a request: the client's defaults, then the
     * per-request ones. 'CURl_I_RAW' keeps iCurl from re-encoding the body,
     * so the bytes that were signed are the bytes that are sent.
     *
     * @param array $options Extra options for this call.
     * @return array
     */
    protected function curl(array $options = []): array
    {
        $all = [
            CURLOPT_TIMEOUT => (int)$this->timeout,
            CURLOPT_CONNECTTIMEOUT => (int)$this->connect_timeout,
            CURLOPT_ENCODING => 'gzip',
            'CURl_I_RAW' => true,
            'CURl_I_HEADERS' => true,
        ];
        if ($this->proxy)
            $all['CURl_I_PROXY'] = $this->proxy;
        foreach ($this->options as $index => $value)
            $all[$index] = $value;
        foreach ($options as $index => $value)
            $all[$index] = $value;
        return $all;
    }

    /**
     * Turns an iCurl result into one shape for every endpoint.
     *
     * A FameEX error payload is {"code": -1121, "msg": "..."}; a success is
     * the payload itself, sometimes wrapped in code/msg/data as the spot
     * ticker does. HTTP 504 and the 5XX family are reported as unknown, not
     * as failed: the request may well have been executed.
     *
     * @param array $result The iCurl result.
     * @return array status, http, code, tag, message, data, flags and raw.
     */
    protected function normalize(array $result): array
    {
        $http = (int)(isset($result['request_info']['http_code']) ? $result['request_info']['http_code'] : 0);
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

        return [
            'status' => $status,
            'http' => $http,
            'code' => $code,
            'tag' => $failed_code ? Codes::tag($code) : null,
            'cause' => $failed_code ? Codes::cause($code) : null,
            'message' => $status
                ? 'The operation was successful.'
                : ($message ?: (isset($result['message']) && $result['message'] ? $result['message'] : 'The FameEX request failed.')),
            'data' => $status ? $data : null,
            'error' => $status ? null : $payload,
            'rate_limited' => in_array($http, [429, 418], true) || ($failed_code && Codes::is_rate_limited($code)),
            'banned' => $http === 418,
            'unknown' => $http === 504 || ($http >= 500 && $http < 600) || ($failed_code && Codes::is_unknown_state($code)),
            'auth_failed' => $failed_code && Codes::is_auth_failed($code),
            'time' => isset($result['executed_time']) ? $result['executed_time'] : null,
            'raw' => $result,
        ];
    }

    /**
     * Tells whether a result failed before the server answered, which is the
     * only case worth retrying on the backup host. A 4XX or 5XX answer is a
     * real answer and is not retried.
     *
     * @param array $result The iCurl result.
     * @return bool
     */
    protected function unreachable(array $result): bool
    {
        $http = (int)(isset($result['request_info']['http_code']) ? $result['request_info']['http_code'] : 0);
        return $http === 0;
    }

    /**
     * Builds a failed response for an error found before sending anything.
     *
     * @param int $code The FameEX code that describes the problem.
     * @param string $message What is missing.
     * @return array The normalized response.
     */
    protected function failure(int $code, string $message): array
    {
        $response = [
            'status' => false,
            'http' => 0,
            'code' => $code,
            'tag' => Codes::tag($code),
            'cause' => Codes::cause($code),
            'message' => $message,
            'data' => null,
            'error' => null,
            'rate_limited' => false,
            'banned' => false,
            'unknown' => false,
            'auth_failed' => true,
            'time' => null,
            'raw' => null,
        ];
        if ($this->throw)
            throw FameEXException::of($response);
        return $response;
    }

    /**
     * Tests the connectivity of the section's REST API.
     *
     * @return array The normalized response.
     */
    public function ping(): array
    {
        return $this->get(static::PATH_PING);
    }

    /**
     * Reads the server time and timezone.
     *
     * @return array The normalized response.
     */
    public function time(): array
    {
        return $this->get(static::PATH_TIME);
    }

    /**
     * Measures the difference between the server clock and the local one and
     * keeps it, so every later X-CH-TS is sent on the server's clock. Run it
     * once at start-up, and again after -1021 INVALID_TIMESTAMP.
     *
     * @return array The normalized response of the time endpoint, with the
     *               measured offset in milliseconds added as 'offset'.
     */
    public function sync(): array
    {
        $before = round(microtime(true) * 1000);
        $response = $this->time();
        if (!$response['status'])
            return $response;
        $after = round(microtime(true) * 1000);
        $server = null;
        foreach (['serverTime', 'server_time', 'timestamp', 'ts'] as $index)
            if (is_array($response['data']) && isset($response['data'][$index])) {
                $server = (float)$response['data'][$index];
                break;
            }
        if ($server === null)
            return $response;
        $this->offset = (int)round($server - ($before + ($after - $before) / 2));
        $response['offset'] = $this->offset;
        return $response;
    }
}
