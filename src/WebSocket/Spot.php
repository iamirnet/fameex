<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The spot market stream. Payloads arrive as plain JSON text, the channel
 * suffix of a K-line is the short form ('1m', '1h', '1M'), and the depth
 * channel is incremental, so a local book is kept through OrderBook.
 */

namespace iAmirNet\FameEX\WebSocket;

use iAmirNet\Exchange\WebSocket\OrderBook;
use iAmirNet\Exchange\WebSocket\Stream;

use iAmirNet\FameEX\Enums;

class Spot extends Stream
{
    const URL = 'wss://wsapi.fameex.com/v1/ws/stream/public';

    /**
     * The spot stream has no second endpoint: the documentation names only
     * this one, and the host its placeholder table carries (ws.fameex.com)
     * does not serve the stream. A reconnect therefore stays on URL.
     */
    const URL_BACKUP = '';
    const PACKED = false;

    /**
     * Builds a channel name. Pair names are lowercase on this stream.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param string $suffix The channel suffix, e.g. 'trade'.
     * @return string
     */
    public static function channel(string $symbol, string $suffix): string
    {
        return 'market_' . strtolower($symbol) . '_' . $suffix;
    }

    /**
     * Sends the heartbeat the stream expects, which answers with
     * {"data": {"channel": "pong"}}.
     *
     * @return bool Whether the frame was written.
     */
    public function ping(): bool
    {
        return $this->send('heartbeat', ['channel' => 'ping']);
    }

    /**
     * Subscribes to the incremental order book depth of a pair.
     *
     * Every event carries pre_update_id and last_update_id; feed them to an
     * OrderBook to keep a correct local copy.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function depth(string $symbol, $cb_id = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'depth_step'), $this->cb($cb_id));
    }

    /**
     * Subscribes to the trades of a pair.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function trade(string $symbol, $cb_id = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'trade'), $this->cb($cb_id));
    }

    /**
     * Subscribes to the 24 hour ticker of a pair.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function ticker(string $symbol, $cb_id = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'ticker'), $this->cb($cb_id));
    }

    /**
     * Subscribes to the K-lines of a pair.
     *
     * A REST interval such as '60min' is accepted and converted to the
     * suffix this stream uses ('1h').
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param string $interval One of Enums::WS_INTERVALS, or a REST interval.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function kline(string $symbol, string $interval = '1m', $cb_id = null): bool
    {
        return $this->subscribe(static::channel($symbol, 'kline_' . Enums::ws_interval($interval)), $this->cb($cb_id));
    }

    /**
     * Unsubscribes from a channel of a pair.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param string $suffix The channel suffix, e.g. 'trade' or 'kline_1m'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function off(string $symbol, string $suffix, $cb_id = null): bool
    {
        return $this->unsubscribe(static::channel($symbol, $suffix), $this->cb($cb_id));
    }

    /**
     * Wraps an optional business id into the params of an event.
     *
     * @param string|null $cb_id The business id.
     * @return array
     */
    protected function cb($cb_id = null): array
    {
        return $cb_id === null || $cb_id === '' ? [] : ['cb_id' => (string)$cb_id];
    }

    /**
     * Opens a local order book for a pair and keeps it up to date from the
     * incremental depth channel.
     *
     * The snapshot comes from the spot REST client, as the documentation's
     * synchronization procedure asks.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @param \iAmirNet\FameEX\Spot|null $rest The client that reads the
     *                                         snapshot; a fresh one when null.
     * @return OrderBook The book, already subscribed.
     */
    public function book(string $symbol, $rest = null): OrderBook
    {
        $book = new OrderBook($symbol, $rest ?: new \iAmirNet\FameEX\Spot());
        $channel = static::channel($symbol, 'depth_step');
        $this->on('depth', function ($message) use ($book, $channel) {
            if ($this->channel_of($message) === $channel)
                $book->apply(isset($message['tick']) ? $message['tick'] : []);
        });
        $this->depth($symbol);
        return $book;
    }
}
