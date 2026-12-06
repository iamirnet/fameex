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
require_once __DIR__ . '/../src/helpers.php';

use iAmirNet\FameEX\Codes;
use iAmirNet\FameEX\Enums;
use iAmirNet\FameEX\Futures;
use iAmirNet\FameEX\Spot;
use iAmirNet\FameEX\WebSocket\OrderBook;
use iAmirNet\FameEX\WebSocket\Socket;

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
$futures = new Futures();
$check($futures->host === 'futuresopenapi.fameex.com', 'the futures host is the documented one');
$client->on_backup();
$check($client->host === 'openapi.fameex.net', 'on_backup swaps the hosts');

// ---- the order body
$data = $client->data('btcusdt', 'buy', 'limit', 0.01, 47651.29, 'ref-1');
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

// ---- gzip, which the futures stream packs everything but its heartbeat in
$check(Socket::inflate('{"pong":1}') === '{"pong":1}', 'plain JSON is not inflated');
$check(Socket::inflate(gzencode('{"channel":"x"}')) === '{"channel":"x"}', 'a gzip payload is inflated');

// ---- the local order book
$rest = new SpotProbe();
$rest->snapshot = ['update_id' => '9164838', 'bids' => [['100', '1']], 'asks' => [['101', '2']]];
$book = new OrderBook('BTCUSDT', $rest);
$book->apply(['pre_update_id' => '9164830', 'last_update_id' => '9164837', 'bids' => [['100', '5']], 'asks' => []]);
$check($book->ready === true, 'the first event seeds the book from a snapshot');
$check($book->bids['100'] === '1', 'an event the snapshot already contains is discarded');
$book->apply(['pre_update_id' => '9164839', 'last_update_id' => '9164840', 'bids' => [['100', '3'], ['99', '7']], 'asks' => [['101', '0']]]);
$check($book->bids['100'] === '3' && $book->bids['99'] === '7', 'a later event updates the bids');
$check(!isset($book->asks['101']), 'a zero quantity removes the level');
$check($book->update_id === '9164840', 'the book keeps the last update id');
$best = $book->best();
$check($best['bid'][0] === '100' && $best['bid'][1] === '3', 'the best bid is the highest price');

$before = $book->resyncs;
$rest->snapshot = ['update_id' => '9164902', 'bids' => [['100', '1']], 'asks' => [['101', '2']]];
$book->apply(['pre_update_id' => '9164899', 'last_update_id' => '9164901', 'bids' => [], 'asks' => []]);
$check($book->resyncs === $before + 1, 'a gap in the update ids triggers a resync');
$check($book->ready === true && $book->update_id === '9164902', 'the resync leaves the book on the new snapshot');
$check($book->bids['100'] === '1', 'the resync replaces the levels with the snapshot');

// a snapshot that stays older than the buffered events leaves the book unready
$stale = new SpotProbe();
$stale->snapshot = ['update_id' => '10', 'bids' => [['1', '1']], 'asks' => [['2', '1']]];
$unready = new OrderBook('BTCUSDT', $stale);
$unready->apply(['pre_update_id' => '98', 'last_update_id' => '99', 'bids' => [], 'asks' => []]);
$check($unready->ready === false && $unready->error !== null, 'a snapshot older than the events is refused');

$old = $book->applied;
$book->apply(['pre_update_id' => '9164000', 'last_update_id' => '9164001', 'bids' => [['1', '1']], 'asks' => []]);
$check($book->applied === $old && !isset($book->bids['1']), 'an event older than the book is ignored');

$depth = $book->depth(1);
$check(count($depth['bids']) === 1 && $depth['update_id'] === '9164902', 'the book renders as a depth payload');

// ---- the websocket framing, over a stream in memory instead of a socket
class SocketProbe extends Socket
{
    public function attach($handle)
    {
        $this->handle = $handle;
        return $this;
    }

    public static function server_frame(int $opcode, string $payload, bool $final = true): string
    {
        $length = strlen($payload);
        $header = chr(($final ? 0x80 : 0x00) | $opcode);
        if ($length < 126) $header .= chr($length);
        elseif ($length < 65536) $header .= chr(126) . pack('n', $length);
        else $header .= chr(127) . pack('J', $length);
        return $header . $payload;
    }
}

$handle = fopen('php://temp', 'r+');
$socket = (new SocketProbe('wss://example.test/ws'))->attach($handle);
$check($socket->text('ping') === true, 'a text frame is written');
rewind($handle);
$written = stream_get_contents($handle);
$check(ord($written[0]) === 0x81, 'the frame is a final text frame');
$check((ord($written[1]) & 0x80) === 0x80, 'a client frame is masked');
$check((ord($written[1]) & 0x7F) === 4, 'the payload length is in the header');
$mask = substr($written, 2, 4);
$masked = substr($written, 6);
$unmasked = '';
for ($index = 0; $index < strlen($masked); $index++)
    $unmasked .= $masked[$index] ^ $mask[$index % 4];
$check($unmasked === 'ping', 'the masked payload unmasks to what was sent');

$handle = fopen('php://temp', 'r+');
fwrite($handle, SocketProbe::server_frame(Socket::OP_TEXT, '{"event_rep":"","channel":"system"}'));
fwrite($handle, SocketProbe::server_frame(Socket::OP_TEXT, '{"a":1}', false));
fwrite($handle, SocketProbe::server_frame(Socket::OP_CONTINUATION, '{"b":2}'));
fwrite($handle, SocketProbe::server_frame(Socket::OP_TEXT, str_repeat('x', 200)));
rewind($handle);
$socket = (new SocketProbe('wss://example.test/ws'))->attach($handle);
$first = $socket->receive(1);
$check($first && $first['payload'] === '{"event_rep":"","channel":"system"}', 'a server frame is read back');
$second = $socket->receive(1);
$check($second && $second['payload'] === '{"a":1}{"b":2}', 'a fragmented message is assembled');
$third = $socket->receive(1);
$check($third && strlen($third['payload']) === 200, 'a two byte length is read');

echo "ok: {$checks} checks passed\n";
