# iAmirNet/FameEX

A PHP connector for the FameEX OpenAPI: spot REST, contract (futures) REST
and both market websockets. It is built on
[iamirnet/exchange-connector](https://github.com/iamirnet/exchange-connector),
which owns the response shape, the proxy setting, the websocket client and
the local order book; HTTP goes through
[iamirnet/curl](https://github.com/iamirnet/curl) (`^2.1`). This package adds
what is FameEX's own: the hosts, the `X-CH-SIGN` signature, the endpoints,
the channels and the return-code table.

```
composer require iamirnet/fameex
```

## Hosts

| Section | REST | Backup |
| :------ | :--- | :----- |
| Spot | `https://openapi.fameex.com` | `https://openapi.fameex.net` |
| Contracts | `https://futuresopenapi.fameex.com` | `https://futuresopenapi.fameex.net` |

| Stream | Endpoint | Backup |
| :----- | :------- | :----- |
| Spot | `wss://wsapi.fameex.com/v1/ws/stream/public` | none |
| Contracts | `wss://futuresws.fameex.com/kline-api/ws` | `wss://futuresws.fameex.net/kline-api/ws` |

A transport failure (no answer at all) retries once on the backup host; an
HTTP answer, whatever its status, is never retried.

## Spot

```php
$spot = i_fameex_spot();                       // public endpoints only
$spot = i_fameex_spot('API-KEY', 'API-SECRET');

$spot->ping();
$spot->time();
$spot->sync();                                  // aligns X-CH-TS with the server clock
$spot->symbols();
$spot->depth('BTCUSDT', 100);
$spot->ticker();
$spot->trades('BTCUSDT', 100);
$spot->klines('BTCUSDT', '1min', 300);
$spot->snapshot('BTCUSDT');                     // order book snapshot for the depth stream

$spot->order('BTCUSDT', 'BUY', 'LIMIT', '0.01', '47651.29', 'ref-1');
$spot->test_order('BTCUSDT', 'BUY', 'LIMIT', '0.01', '47651.29');
$spot->batch_orders('ETHUSDT', [['price' => '2100', 'volume' => '1', 'side' => 'BUY', 'batchType' => 'LIMIT']]);
$spot->order_query('ethusdt', '150695552109032492');
$spot->cancel('ethusdt', '150695552109032492');
$spot->batch_cancel('BTCUSDT', [123, 456]);
$spot->open_orders('ethusdt', 1000);
$spot->my_trades('BTCUSDT', 100);
$spot->balance('BTC,ETH,USDT');                 // USER_DATA, up to 20 assets
```

Case matters, and it is not the same everywhere: the trading, market and
balance endpoints want an uppercase pair (`BTCUSDT`), while the order query,
cancel and open-order endpoints want it lowercase (`ethusdt`). Both are
applied for you, so pass whichever you have.

## Contracts

```php
$futures = i_fameex_futures('API-KEY', 'API-SECRET');

$futures->contracts();
$futures->depth('E-BTC-USDT', 100);
$futures->ticker('E-BTC-USDT');
$futures->index('E-BTC-USDT');                  // index price, mark price, funding rates
$futures->klines('E-BTC-USDT', '1day', 300, $start, $end);

$futures->order('E-BTC-USDT', 'BUY', 'OPEN', '2', '67000');
$futures->order('E-BTC-USDT', 'BUY', 'OPEN', '2', '67000', 'LIMIT', Enums::POSITION_ISOLATED, 'POST_ONLY', 'ref-1');
$futures->condition_order('E-BTC-USDT', 'SELL', 'CLOSE', '2', '67000', Enums::TRIGGER_TAKE_PROFIT, '68000');
$futures->cancel('E-BTC-USDT', '256609229205684228');
$futures->cancel_trigger('E-BTC-USDT', '256609229205684228');
$futures->order_query('E-BTC-USDT', '256609229205684228');
$futures->open_orders('E-BTC-USDT');
$futures->order_history('E-BTC-USDT', 100, $from_id);
$futures->my_trades('E-BTC-USDT', 100, $from_trade_id);

$futures->position_model('E-BTC-USDT', Enums::POSITION_MODEL_HEDGED);
$futures->margin_model('E-BTC-USDT', Enums::MARGIN_ISOLATED);
$futures->leverage('E-BTC-USDT', 20);
$futures->positions('E-BTC-USDT', 10, 1);
```

Passing `timeInForce` sets the order type to `LIMIT`, as the endpoint itself
does. `order_history` and `positions` are POST endpoints even though they
only read.

## The response

Every call returns the shared shape, the same one the other connectors in
this family answer with:

```php
[
  'status'  => true,          // false on a transport failure or a non-zero return code
  'exchange' => 'fameex',
  'section'  => 'spot',       // or 'futures'
  'http'    => 200,
  'code'    => null,          // the FameEX code, when the answer carried one
  'tag'     => null,          // e.g. 'INVALID_SIGNATURE'
  'cause'   => null,          // what the documentation says causes it
  'message' => 'The operation was successful.',
  'data'    => [...],         // the payload, unwrapped out of a code/msg/data envelope
  'error'   => null,          // the raw error payload when status is false
  'rate_limited' => false,    // HTTP 429/418, or code -1003
  'banned'       => false,    // HTTP 418
  'unknown'      => false,    // HTTP 504 or 5XX, or code -1007/-1006
  'auth_failed'  => false,    // key, signature, timestamp or IP refused
  'limits'  => null,          // FameEX sends no rate limit counters
  'time'    => 0.213,
  'raw'     => [...],         // the whole iCurl result
]
```

`unknown` is the one to respect: an HTTP 504, a `-1007 TIMEOUT` or a
`-1006 UNEXPECTED_RESP` does **not** mean the order failed. Confirm with
`order_query` before resending.

Set `$client->throw = true` to get a `FameEXException` instead of a failed
response, and `$client->proxy` or `$client->through('socks5://127.0.0.1:1080')`
to send every request, REST and websocket alike, through a proxy. `Codes::tag()`, `Codes::message()`, `Codes::cause()` and
`i_fameex_code(-1022)` read the whole documented table.

## Signing

Signed endpoints (`TRADE`, `USER_DATA`) send `X-CH-APIKEY`, `X-CH-TS` and
`X-CH-SIGN`, where the signature is
`hash_hmac('sha256', timestamp + METHOD + requestPath + body, secret)`.
`requestPath` keeps its leading slash and its query string, and `body` is the
exact JSON that goes out, so what is signed is byte for byte what is sent.
When a signature is refused, `$client->last_payload` holds the string that
was signed and `$client->last` the whole request, which is what the FAQ asks
you to compare.

The server rejects a request whose `X-CH-TS` is older than 5000 ms or more
than a second ahead of its own clock. Call `sync()` once at start-up (and
again after `-1021`) to measure the difference and carry it in every later
timestamp; `$client->recv_window = 5000` widens the window where the API
allows it.

## Websockets

```php
$ws = i_fameex_spot_ws();
$ws->on('ticker', function ($message) { /* $message['tick'] */ });
$ws->on('trade',  function ($message) { /* $message['data'] */ });
$ws->on('kline',  function ($message) { });
$ws->on('depth',  function ($message) { });
$ws->ticker('BTCUSDT');
$ws->trade('BTCUSDT');
$ws->kline('BTCUSDT', '1m');      // '60min' is accepted and converted to '1h'
$ws->depth('BTCUSDT');
$ws->listen();                     // or $ws->listen(30), or $ws->tick() in your own loop
```

```php
$fws = i_fameex_futures_ws();
$fws->depth('E-BTC-USDT');         // full book, sides named asks and buys
$fws->trade('E-BTC-USDT');
$fws->ticker('E-BTC-USDT');
$fws->kline('E-BTC-USDT', '1min'); // this stream keeps the long interval names
$fws->history('E-BTC-USDT', '5min', null, 100);   // one answer on the 'history' handler
$fws->recent('E-BTC-USDT');
$fws->listen();
```

Handlers: `message` for everything decoded, then `depth`, `trade`, `kline`,
`ticker`, `history`, `system`, `pong`, `open`, `close` and `error`.

Details the two streams do not share:

- The spot stream sends plain JSON; the contract stream gzips everything but
  its heartbeat, which is unpacked for you.
- Spot channels are `market_<lowercase pair>_<suffix>` with short K-line
  suffixes (`1m`, `1h`, `1M`); contract channels are
  `market_e_btcusdt_<suffix>` with long ones (`1min` … `1month`), and
  `E-BTC-USDT` is converted to `e_btcusdt` for you.
- Spot depth is incremental; contract depth is a full book.
- The heartbeat goes out after `$stream->heartbeat` seconds of silence (15 by
  default, under the 30 the documentation asks for). Spot answers the
  `heartbeat` event with `{"data":{"channel":"pong"}}`; the contract stream
  takes `{"ping": <ms>}`, or the plain string with
  `$fws->heartbeat_text = true`.
- A contract `req` is only answered when it carries a `cb_id`, so one is sent
  for you when you do not pass it.
- A dropped connection is reopened and every subscription replayed, as the
  FAQ recommends; `$stream->reconnect = false` turns that off.

### A local spot order book

The spot depth channel is incremental, so a correct local book needs the
synchronization the documentation describes. `OrderBook` does it: it buffers
the events, takes a snapshot, drops the events the snapshot already contains,
applies the rest, and resyncs whenever `pre_update_id` shows a missed event.

```php
$ws = i_fameex_spot_ws();
$book = $ws->book('BTCUSDT');                 // subscribes and keeps itself up to date
$book->on_change(function ($book) {
    $best = $book->best();                     // ['bid' => [price, qty], 'ask' => [...]]
});
$ws->listen();

$book->depth(20);    // the book as a REST-shaped depth payload
$book->resyncs;      // how many gaps have been recovered from
```

## Notes from the live API

- `sync()` is not cosmetic. On a machine whose clock is off by an hour, every
  signed call fails with `-1021` without it.
- The spot ticker endpoint (`/v2/public/ticker`) answers with its own
  `code`/`msg`/`data` envelope and returns every pair at once, keyed
  `MNT_USDT`; the other spot endpoints answer with the payload directly.
- The spot snapshot used for the order book comes from
  `https://spotapi.fameex.com/spot/v1/market/orderbook`, not from the
  OpenAPI host, and carries `update_id` next to `bids` and `asks`.
- Contract K-lines answer `1day` and above; the intraday intervals come back
  as an empty list for some contracts even with `startTime`/`endTime`. Use
  the `kline` channel of the stream for intraday data.
- Spot batch orders are documented but commented out upstream, so treat
  `batch_orders()` as available only where your account has it enabled.
- The OpenAPI has no wallet section: no deposit address, deposit or
  withdrawal history, withdrawal, network list or transfer between accounts
  (checked against the docs and the official Python connector, December
  2026). The API key page mentions a withdrawal permission, but no endpoint
  uses it. `balance()` is the only account call; deposits and withdrawals
  are done on the website.

## Where the pieces live

Everything over HTTP goes through `iAmirNet\Curl`. A websocket does not:
after the handshake it needs to write frames on a connection that stays
open, which the cURL extension does not expose to PHP, so the shared package
carries a small RFC 6455 client on a stream socket. The client, the stream
loop (heartbeat, reconnect, dispatch) and the order book all live in
`iamirnet/exchange-connector`; `WebSocket\Spot` and `WebSocket\Futures` here
only name FameEX's channels and its heartbeat.

## Self-check

```
php tests/run.php
```

It signs, builds, decodes and runs the order book without touching the
network.
