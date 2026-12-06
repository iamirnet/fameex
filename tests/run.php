<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The self-check of the package: it signs, builds and decodes without
 * touching the network, so it can run anywhere.
 *
 *     php tests/run.php
 */

spl_autoload_register(function ($class) {
    $roots = [
        'iAmirNet\\FameEX\\' => __DIR__ . '/../src/',
        'iAmirNet\\Exchange\\' => __DIR__ . '/../../exchange-connector/src/',
        'iAmirNet\\Curl\\' => __DIR__ . '/../../curl/src/',
    ];
    foreach ($roots as $prefix => $root) {
        if (strpos($class, $prefix) !== 0)
            continue;
        $path = $root . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});
require_once __DIR__ . '/../../exchange-connector/src/helpers.php';
require_once __DIR__ . '/../../exchange-connector/src/helpers.php';
require_once __DIR__ . '/../src/helpers.php';

use iAmirNet\FameEX\Codes;
use iAmirNet\FameEX\Enums;
use iAmirNet\FameEX\Futures;
use iAmirNet\FameEX\Spot;
use iAmirNet\Exchange\WebSocket\OrderBook;
use iAmirNet\Exchange\WebSocket\Socket;

$checks = 0;
$check = function ($condition, $name) use (&$checks) {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAILED: {$name}\n");
        exit(1);
    }
};

/**
 * A spot client with the protected pieces opened up, and a snapshot that
 * comes from memory instead of the network.
 */
class SpotProbe extends Spot
{
    public $snapshot = [];

    public function read(array $result): array
    {
        return $this->normalize($result);
    }

    public function data(string $symbol, string $side, string $type, $volume, $price = null, $client = null): array
    {
        return $this->order_data($symbol, $side, $type, $volume, $price, $client);
    }

    public function snapshot(string $symbol): array
    {
        return ['status' => true, 'data' => $this->snapshot, 'message' => 'ok'];
    }
}

// ---- the signature, against the formula the documentation's PHP example uses
$client = new SpotProbe('your API-KEY', 'your API-SECRET');
$timestamp = 1705039779880;
$path = '/sapi/v1/order?orderId=12&symbol=ethusdt';
$expected = hash_hmac('sha256', $timestamp . 'GET' . $path, 'your API-SECRET');
$check($client->sign($timestamp, 'GET', $path) === $expected, 'the GET signature follows timestamp + method + requestPath');
$check($client->payload($timestamp, 'get', $path) === $timestamp . 'GET' . $path, 'the signed string upper-cases the method');

$body = json_encode(['symbol' => 'BTCUSDT', 'price' => '9300', 'volume' => '1', 'side' => 'BUY', 'type' => 'LIMIT'], JSON_UNESCAPED_SLASHES);
$expected = hash_hmac('sha256', $timestamp . 'POST' . '/sapi/v1/order/test' . $body, 'your API-SECRET');
$check($client->sign($timestamp, 'POST', '/sapi/v1/order/test', $body) === $expected, 'the POST signature appends the body');
$check($client->body(['a' => 'b/c']) === '{"a":"b/c"}', 'the body keeps slashes unescaped');
$check($client->body('{"raw":1}') === '{"raw":1}', 'an encoded body is sent as it is');
$check($client->body(null) === '', 'no body signs as an empty string');

// ---- the query string, which is part of what gets signed
$check($client->query([]) === '', 'no parameters make no query string');
$check($client->query(['symbol' => 'BTCUSDT', 'limit' => 100]) === '?symbol=BTCUSDT&limit=100', 'the query keeps the given order');
$check($client->query(['symbol' => 'BTCUSDT', 'limit' => null, 'from' => '']) === '?symbol=BTCUSDT', 'empty parameters are dropped');
$check($client->query(['flag' => true]) === '?flag=true', 'booleans are sent as true and false');

// ---- hosts and endpoints
$check($client->host === 'openapi.fameex.com' && $client->backup === 'openapi.fameex.net', 'the spot hosts are the documented ones');
$check($client->curl()['CURl_I_RAW'] === true, 'the signed body is sent to cURL untouched');
$check(!isset($client->curl()['CURl_I_PROXY']), 'no proxy option is set when none is configured');
$client->through('socks5://127.0.0.1:1080');
$check($client->curl()['CURl_I_PROXY'] === 'socks5://127.0.0.1:1080', 'a configured proxy reaches cURL');
$client->through(null);
$futures = new Futures();
$check($futures->host === 'futuresopenapi.fameex.com', 'the futures host is the documented one');
$client->on_backup();
$check($client->host === 'openapi.fameex.net', 'on_backup swaps the hosts');

// ---- the order body
$data = $client->data('btcusdt', 'buy', 'limit', 0.01, 47651.29, 'ref-1');
$check($client->proxy === null, 'the proxy can be cleared again');
$check($data['symbol'] === 'BTCUSDT' && $data['side'] === 'BUY' && $data['type'] === 'LIMIT', 'the order body is upper-cased');
$check($data['volume'] === '0.01' && $data['price'] === '47651.29', 'quantities and prices go out as strings');
$check($data['newClientOrderId'] === 'ref-1', 'a client order id is passed through');
$check(!isset($client->data('BTCUSDT', 'SELL', 'MARKET', 1)['price']), 'a market order carries no price');

// ---- the normalized response
$failed = $client->read([
    'status' => false,
    'response' => ['code' => -1022, 'msg' => 'Invalid signature'],
    'request_info' => ['http_code' => 400],
]);
$check($failed['status'] === false && $failed['code'] === -1022, 'an error payload keeps its code');
$check($failed['tag'] === 'INVALID_SIGNATURE' && $failed['auth_failed'] === true, 'an error code is named and classified');

$unknown = $client->read(['status' => false, 'response' => '', 'request_info' => ['http_code' => 504]]);
$check($unknown['unknown'] === true, 'HTTP 504 is reported as an unknown outcome, not a failure');
$limited = $client->read(['status' => false, 'response' => '', 'request_info' => ['http_code' => 429]]);
$check($limited['rate_limited'] === true && $limited['banned'] === false, 'HTTP 429 is a rate limit warning');
$banned = $client->read(['status' => false, 'response' => '', 'request_info' => ['http_code' => 418]]);
$check($banned['banned'] === true, 'HTTP 418 is a ban');

$ok = $client->read(['status' => true, 'response' => ['timezone' => 'UTC', 'serverTime' => 1705039779880], 'request_info' => ['http_code' => 200]]);
$check($ok['status'] === true && $ok['data']['serverTime'] === 1705039779880, 'a success returns its payload');
$wrapped = $client->read(['status' => true, 'response' => ['code' => '0', 'msg' => 'Succeed', 'data' => [['base_id' => 'MNT']]], 'request_info' => ['http_code' => 200]]);
$check($wrapped['status'] === true && $wrapped['data'][0]['base_id'] === 'MNT', 'a code/msg/data envelope is unwrapped');

// ---- a signed call without credentials never leaves the process
$anonymous = new SpotProbe();
$refused = $anonymous->balance('BTC');
$check($refused['status'] === false && (int)$refused['code'] === -1002, 'a signed call without an API key is refused locally');

// ---- return codes
$check(Codes::tag(-1021) === 'INVALID_TIMESTAMP' && Codes::tag(1021) === 'INVALID_TIMESTAMP', 'codes are read with either sign');
$check(Codes::is_unknown_state(-1007) === true, 'a timeout leaves an unknown state');
$check(Codes::is_rate_limited(-1003) === true, 'too many requests is a rate limit');
$check(Codes::tag(-9999) === null, 'an unlisted code has no tag');
$check(i_fameex_code(-2017)['tag'] === 'BALANCE_NOT_ENOUGH', 'the helper reads a code');

// ---- enumerations and intervals
$check(Enums::ws_interval('60min') === '1h' && Enums::ws_interval('1month') === '1M', 'REST intervals map to websocket suffixes');
$check(Enums::ws_interval('15m') === '15m', 'a websocket suffix is left alone');
$check(Enums::time_in_force(5) === 'POST_ONLY', 'the numeric timeInForce is named');
$check(Enums::is_closed('Partially Filled/Cancelled') === true && Enums::is_closed('New Order') === false, 'closed statuses are recognized');

// ---- channel names
$check(\iAmirNet\FameEX\WebSocket\Spot::channel('BTCUSDT', 'depth_step') === 'market_btcusdt_depth_step', 'spot channels are lowercase');
$check(\iAmirNet\FameEX\WebSocket\Spot::channel('btcusdt', 'kline_1m') === 'market_btcusdt_kline_1m', 'spot kline channels carry the short suffix');
$check(\iAmirNet\FameEX\WebSocket\Futures::symbol('E-BTC-USDT') === 'e_btcusdt', 'a contract name becomes the stream symbol');
$check(\iAmirNet\FameEX\WebSocket\Futures::symbol('e_btcusdt') === 'e_btcusdt', 'a stream symbol is left alone');
$check(\iAmirNet\FameEX\WebSocket\Futures::channel('E-BTC-USDT', 'depth_step0') === 'market_e_btcusdt_depth_step0', 'futures channels use the stream symbol');

// ---- the subscription book, which a reconnect replays
$stream = new \iAmirNet\FameEX\WebSocket\Spot();
$check($stream->url === 'wss://wsapi.fameex.com/v1/ws/stream/public', 'the spot stream url is the documented one');
$check(\iAmirNet\FameEX\WebSocket\Futures::URL === 'wss://futuresws.fameex.com/kline-api/ws', 'the futures stream url is the documented one');

echo "ok: {$checks} checks passed\n";
