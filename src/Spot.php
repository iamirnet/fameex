<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The FameEX spot OpenAPI. Rate limits are the ones the documentation
 * states next to each endpoint; where it states none, none is noted.
 */

namespace iAmirNet\FameEX;

use iAmirNet\Exchange\Contracts\Market;
use iAmirNet\Exchange\Contracts\Trader;

class Spot extends Client implements Market, Trader
{
    const SECTION = 'spot';

    const HOST = 'openapi.fameex.com';
    const HOST_BACKUP = 'openapi.fameex.net';

    const PATH_PING = '/sapi/v1/ping';
    const PATH_TIME = '/sapi/v1/time';
    const PATH_SYMBOLS = '/sapi/v1/symbols';
    const PATH_DEPTH = '/sapi/v1/depth';
    const PATH_TICKER = '/v2/public/ticker';
    const PATH_TRADES = '/sapi/v1/trades';
    const PATH_KLINES = '/sapi/v1/klines';
    const PATH_ORDER = '/sapi/v2/order';
    const PATH_ORDER_TEST = '/sapi/v1/order/test';
    const PATH_BATCH_ORDERS = '/sapi/v1/batchOrders';
    const PATH_CANCEL = '/sapi/v2/cancel';
    const PATH_BATCH_CANCEL = '/sapi/v1/batchCancel';
    const PATH_OPEN_ORDERS = '/sapi/v2/openOrders';
    const PATH_MY_TRADES = '/sapi/v1/myTrades';
    const PATH_BALANCE = '/sapi/v1/account/balance';

    /**
     * The order book snapshot the websocket's incremental depth channel is
     * synchronized against, which the documentation points at a host of its
     * own rather than at the OpenAPI host.
     */
    const SNAPSHOT_URL = 'https://spotapi.fameex.com/spot/v1/market/orderbook';

    /**
     * The set of trading pairs the market supports, with the precision and
     * the order limits of each.
     *
     * Security: None.
     *
     * @return array The normalized response.
     */
    public function symbols(): array
    {
        return $this->get(static::PATH_SYMBOLS);
    }

    /**
     * The order book of a pair.
     *
     * Security: None.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 100, maximum 100.
     * @return array The normalized response.
     */
    public function depth(string $symbol, $limit = null): array
    {
        return $this->get(static::PATH_DEPTH, ['symbol' => strtoupper($symbol), 'limit' => $limit]);
    }

    /**
     * The 24 hour price change of every pair.
     *
     * This endpoint answers with its own code/msg/data envelope, which the
     * normalized response unwraps into 'data'.
     *
     * Security: None.
     *
     * @return array The normalized response.
     */
    public function ticker($symbol = null): array
    {
        return $this->get(static::PATH_TICKER);
    }

    /**
     * The most recent trades of a pair.
     *
     * Security: None.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 100, maximum 1000.
     * @return array The normalized response.
     */
    public function trades(string $symbol, $limit = null): array
    {
        return $this->get(static::PATH_TRADES, ['symbol' => strtoupper($symbol), 'limit' => $limit]);
    }

    /**
     * The K-lines of a pair.
     *
     * Security: None.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param string $interval One of Enums::SPOT_INTERVALS.
     * @param int|null $limit Default 100, maximum 300.
     * @return array The normalized response.
     */
    public function klines(string $symbol, string $interval = '1min', $limit = null): array
    {
        return $this->get(static::PATH_KLINES, [
            'symbol' => strtoupper($symbol),
            'interval' => $interval,
            'limit' => $limit,
        ]);
    }

    /**
     * Places an order. Rate limit: 100 requests per 2 seconds.
     *
     * Security: TRADE.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param string $side Enums::SIDE_BUY or Enums::SIDE_SELL.
     * @param string $type Enums::TYPE_LIMIT or Enums::TYPE_MARKET.
     * @param string|float $volume The order quantity, within the pair's limits.
     * @param string|float|null $price The order price, required for a LIMIT order.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts.
     * @return array The normalized response.
     */
    public function order(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
    {
        return $this->post(static::PATH_ORDER, $this->order_data($symbol, $side, $type, $volume, $price, $client_id, $extra));
    }

    /**
     * Validates an order without sending it to the matching engine.
     *
     * Security: TRADE.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param string $side Enums::SIDE_BUY or Enums::SIDE_SELL.
     * @param string $type Enums::TYPE_LIMIT or Enums::TYPE_MARKET.
     * @param string|float $volume The order quantity.
     * @param string|float|null $price The order price, required for a LIMIT order.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts.
     * @return array The normalized response.
     */
    public function test_order(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
    {
        return $this->post(static::PATH_ORDER_TEST, $this->order_data($symbol, $side, $type, $volume, $price, $client_id, $extra));
    }

    /**
     * Builds the body of an order, dropping what was not given and sending
     * numbers as strings so that no precision is lost on the way.
     *
     * @param string $symbol An uppercase pair name.
     * @param string $side Enums::SIDE_BUY or Enums::SIDE_SELL.
     * @param string $type Enums::TYPE_LIMIT or Enums::TYPE_MARKET.
     * @param string|float $volume The order quantity.
     * @param string|float|null $price The order price.
     * @param string|null $client_id A client order id of your own.
     * @param array $extra Any further field the endpoint accepts.
     * @return array
     */
    protected function order_data(string $symbol, string $side, string $type, $volume, $price = null, $client_id = null, array $extra = []): array
    {
        $data = [
            'symbol' => strtoupper($symbol),
            'volume' => (string)$volume,
            'side' => strtoupper($side),
            'type' => strtoupper($type),
        ];
        if ($price !== null && $price !== '')
            $data['price'] = (string)$price;
        if ($client_id !== null && $client_id !== '')
            $data['newClientOrderId'] = (string)$client_id;
        return array_merge($data, $extra);
    }

    /**
     * Places up to 10 orders at once. Rate limit: 50 requests per 2 seconds.
     *
     * The documentation keeps this endpoint commented out, so treat it as
     * available only where your account has it enabled.
     *
     * Security: TRADE.
     *
     * @param string $symbol An uppercase pair name, e.g. 'ETHUSDT'.
     * @param array $orders Rows of ['price', 'volume', 'side', 'batchType'].
     * @return array The normalized response.
     */
    public function batch_orders(string $symbol, array $orders): array
    {
        $rows = [];
        foreach ($orders as $order) {
            $row = [
                'symbol' => strtoupper(isset($order['symbol']) ? $order['symbol'] : $symbol),
                'volume' => (string)(isset($order['volume']) ? $order['volume'] : 0),
                'side' => strtoupper(isset($order['side']) ? $order['side'] : Enums::SIDE_BUY),
                'batchType' => strtoupper(isset($order['batchType']) ? $order['batchType'] : (isset($order['type']) ? $order['type'] : Enums::TYPE_LIMIT)),
            ];
            if (isset($order['price']) && $order['price'] !== '')
                $row['price'] = (string)$order['price'];
            $rows[] = $row;
        }
        return $this->post(static::PATH_BATCH_ORDERS, ['symbol' => strtoupper($symbol), 'orders' => $rows]);
    }

    /**
     * Reads one order. Rate limit: 20 requests per 2 seconds.
     *
     * The pair name of this endpoint is lowercase, unlike the trading ones.
     *
     * Security: TRADE.
     *
     * @param string $symbol A lowercase pair name, e.g. 'ethusdt'.
     * @param string|int $order_id The order id the exchange generated.
     * @return array The normalized response.
     */
    public function order_query(string $symbol, $order_id): array
    {
        return $this->get(static::PATH_ORDER, [
            'orderId' => (string)$order_id,
            'symbol' => strtolower($symbol),
        ], static::AUTH_TRADE);
    }

    /**
     * Cancels one order. Rate limit: 100 requests per 2 seconds.
     *
     * Security: TRADE.
     *
     * @param string $symbol A lowercase pair name, e.g. 'ethusdt'.
     * @param string|int $order_id The order id the exchange generated.
     * @return array The normalized response.
     */
    public function cancel(string $symbol, $order_id): array
    {
        return $this->post(static::PATH_CANCEL, [
            'orderId' => (string)$order_id,
            'symbol' => strtolower($symbol),
        ]);
    }

    /**
     * Cancels up to 10 orders at once. Rate limit: 50 requests per 2 seconds.
     *
     * Order ids go out as numbers, as the endpoint expects.
     *
     * Security: TRADE.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param array $order_ids The order ids to cancel.
     * @return array The normalized response.
     */
    public function batch_cancel(string $symbol, array $order_ids): array
    {
        return $this->post(static::PATH_BATCH_CANCEL, [
            'symbol' => strtoupper($symbol),
            'orderIds' => array_values(array_map(function ($id) { return (int)$id; }, $order_ids)),
        ]);
    }

    /**
     * The orders that are still working. Rate limit: 20 requests per 2 seconds.
     *
     * Security: TRADE.
     *
     * @param string $symbol A lowercase pair name, e.g. 'ethusdt'.
     * @param int $limit Maximum 1000.
     * @return array The normalized response.
     */
    public function open_orders(string $symbol, $limit = 100): array
    {
        return $this->get(static::PATH_OPEN_ORDERS, [
            'symbol' => strtolower($symbol),
            'limit' => $limit,
        ], static::AUTH_TRADE);
    }

    /**
     * Your own trades on a pair.
     *
     * Security: TRADE.
     *
     * @param string $symbol An uppercase pair name, e.g. 'BTCUSDT'.
     * @param int|null $limit Default 100, maximum 1000.
     * @return array The normalized response.
     */
    public function my_trades(string $symbol, $limit = null): array
    {
        return $this->get(static::PATH_MY_TRADES, [
            'symbol' => strtoupper($symbol),
            'limit' => $limit,
        ], static::AUTH_TRADE);
    }

    /**
     * The balance of up to 20 assets. Rate limit: 20 requests per 2 seconds.
     *
     * Security: USER_DATA.
     *
     * @param string|array $symbols One uppercase asset name, or several.
     * @return array The normalized response.
     */
    public function balance($symbols = null): array
    {
        $list = is_array($symbols) ? $symbols : preg_split('/\s*,\s*/', trim((string)$symbols));
        $list = array_values(array_filter(array_map(function ($asset) { return strtoupper(trim((string)$asset)); }, $list), 'strlen'));
        return $this->get(static::PATH_BALANCE, ['symbols' => implode(',', $list)], static::AUTH_USER_DATA);
    }

    /**
     * The order book snapshot used to seed a local book that the incremental
     * depth channel then keeps up to date.
     *
     * Security: None.
     *
     * @param string $symbol A pair name, e.g. 'BTCUSDT'.
     * @return array The normalized response.
     */
    public function snapshot(string $symbol): array
    {
        $parts = parse_url(static::SNAPSHOT_URL);
        $host = $this->host;
        $scheme = $this->scheme;
        $fallback = $this->fallback;
        $this->host = $parts['host'];
        $this->scheme = isset($parts['scheme']) ? $parts['scheme'] : 'https';
        $this->fallback = false;
        try {
            return $this->get($parts['path'], ['symbol' => strtoupper($symbol)]);
        } finally {
            $this->host = $host;
            $this->scheme = $scheme;
            $this->fallback = $fallback;
        }
    }
}
