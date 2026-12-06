<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The contract market stream. Everything but the heartbeat arrives
 * gzip-compressed, contract names are lowercase with underscores
 * ('e_btcusdt'), the depth channel is a full book rather than an
 * incremental one, and history can be asked for with a 'req' event.
 */

namespace iAmirNet\FameEX\WebSocket;

use iAmirNet\Exchange\WebSocket\Stream;

class Futures extends Stream
{
    const URL = 'wss://futuresws.fameex.com/kline-api/ws';
    const URL_BACKUP = 'wss://futuresws.fameex.net/kline-api/ws';
    const PACKED = true;

    /**
     * @var bool Whether the heartbeat goes out as the plain string 'ping'
     *           instead of {"ping": <milliseconds>}. The documentation
     *           describes both; the JSON form matches the {"pong": <id>}
     *           answer it shows, so it is the default.
     */
    public $heartbeat_text = false;

    /**
     * Builds a channel name out of a contract name.
     *
     * 'E-BTC-USDT' and 'e_btcusdt' are both accepted and both become
     * 'e_btcusdt'.
     *
     * @param string $contract A contract name.
     * @param string $suffix The channel suffix, e.g. 'trade_ticker'.
     * @return string
     */
    public static function channel(string $contract, string $suffix): string
    {
        return 'market_' . static::symbol($contract) . '_' . $suffix;
    }

    /**
     * Normalizes a contract name to the form the stream uses.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @return string e.g. 'e_btcusdt'.
     */
    public static function symbol(string $contract): string
    {
        $name = strtolower(trim($contract));
        if (strpos($name, '-') === false)
            return $name;
        $parts = array_values(array_filter(explode('-', $name), 'strlen'));
        $type = array_shift($parts);
        return $type . '_' . implode('', $parts);
    }

    /**
     * Sends the heartbeat, which answers with {"pong": <id>}.
     *
     * @return bool Whether the frame was written.
     */
    public function ping(): bool
    {
        if (!$this->socket || !$this->socket->connected())
            $this->connect();
        if ($this->heartbeat_text)
            return $this->socket->text('ping');
        return $this->socket->text((string)json_encode(['ping' => (int)round(microtime(true) * 1000)]));
    }

    /**
     * Subscribes to the full order book of a contract.
     *
     * The payload names the two sides 'asks' and 'buys'.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param int $step The depth aggregation step, 0 for none.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function depth(string $contract, int $step = 0, $cb_id = null): bool
    {
        return $this->subscribe(static::channel($contract, 'depth_step' . $step), $this->cb($cb_id));
    }

    /**
     * Subscribes to the trades of a contract.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function trade(string $contract, $cb_id = null): bool
    {
        return $this->subscribe(static::channel($contract, 'trade_ticker'), $this->cb($cb_id));
    }

    /**
     * Subscribes to the 24 hour ticker of a contract.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function ticker(string $contract, $cb_id = null): bool
    {
        return $this->subscribe(static::channel($contract, 'ticker'), $this->cb($cb_id));
    }

    /**
     * Subscribes to the K-lines of a contract.
     *
     * This stream keeps the long interval names: '1min' ... '1month'.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param string $interval e.g. '1min', '60min', '1day', '1month'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function kline(string $contract, string $interval = '1min', $cb_id = null): bool
    {
        return $this->subscribe(static::channel($contract, 'kline_' . $interval), $this->cb($cb_id));
    }

    /**
     * Unsubscribes from a channel of a contract.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param string $suffix The channel suffix, e.g. 'depth_step0'.
     * @param string|null $cb_id A business id echoed back, optional.
     * @return bool Whether the frame was written.
     */
    public function off(string $contract, string $suffix, $cb_id = null): bool
    {
        return $this->unsubscribe(static::channel($contract, $suffix), $this->cb($cb_id));
    }

    /**
     * Asks for historical K-lines, up to 300 rows, answered once on the
     * 'history' handler.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param string $interval e.g. '5min'.
     * @param int|string|null $end Return the rows before this time scale id.
     * @param int|null $size How many rows to return.
     * @param string|null $cb_id A business id echoed back. This stream only
     *                            answers a request that carries one, so '1'
     *                            is sent when nothing is given.
     * @return bool Whether the frame was written.
     */
    public function history(string $contract, string $interval = '1min', $end = null, $size = null, $cb_id = null): bool
    {
        $params = $this->cb($cb_id === null ? '1' : $cb_id);
        if ($end !== null) $params['endIdx'] = (string)$end;
        if ($size !== null) $params['pageSize'] = (int)$size;
        return $this->request(static::channel($contract, 'kline_' . $interval), $params);
    }

    /**
     * Asks for the recent trades of a contract, answered once on the
     * 'history' handler.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param string|null $cb_id A business id echoed back; '1' when nothing
     *                            is given, which this stream requires.
     * @return bool Whether the frame was written.
     */
    public function recent(string $contract, $cb_id = null): bool
    {
        return $this->request(static::channel($contract, 'trade_ticker'), $this->cb($cb_id === null ? '1' : $cb_id));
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
}
