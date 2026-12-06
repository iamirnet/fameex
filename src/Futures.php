<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The FameEX contract (futures) OpenAPI. Contract names are uppercase and
 * carry their type prefix, e.g. 'E-BTC-USDT' for a perpetual.
 */

namespace iAmirNet\FameEX;

class Futures extends Client
{
    const SECTION = 'futures';

    const HOST = 'futuresopenapi.fameex.com';
    const HOST_BACKUP = 'futuresopenapi.fameex.net';

    const PATH_PING = '/fapi/v1/ping';
    const PATH_TIME = '/fapi/v1/time';
    const PATH_CONTRACTS = '/fapi/v1/contracts';
    const PATH_DEPTH = '/fapi/v1/depth';
    const PATH_TICKER = '/fapi/v1/ticker';
    const PATH_INDEX = '/fapi/v1/index';
    const PATH_KLINES = '/fapi/v1/klines';
    const PATH_ORDER = '/fapi/v1/order';
    const PATH_CONDITION_ORDER = '/fapi/v1/conditionOrder';
    const PATH_CANCEL = '/fapi/v1/cancel';
    const PATH_CANCEL_TRIGGER = '/fapi/v1/cancel_trigger_order';
    const PATH_OPEN_ORDERS = '/fapi/v1/openOrders';
    const PATH_ORDER_HISTORICAL = '/fapi/v1/orderHistorical';
    const PATH_MY_TRADES = '/fapi/v1/myTrades';
    const PATH_POSITION_MODEL = '/fapi/v1/edit_user_position_model';
    const PATH_MARGIN_MODEL = '/fapi/v1/edit_user_margin_model';
    const PATH_LEVER = '/fapi/v1/edit_lever';
    const PATH_POSITION_LIST = '/fapi/v1/positionList';

    /**
     * Every contract, with its precision, status, direction and order limits.
     *
     * Security: None.
     *
     * @return array The normalized response.
     */
    public function contracts(): array
    {
        return $this->get(static::PATH_CONTRACTS);
    }

    /**
     * The order book of a contract.
     *
     * Security: None.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param int|null $limit Default 100, maximum 100.
     * @return array The normalized response.
     */
    public function depth(string $contract, $limit = null): array
    {
        return $this->get(static::PATH_DEPTH, ['contractName' => strtoupper($contract), 'limit' => $limit]);
    }

    /**
     * The 24 hour price change of a contract.
     *
     * Security: None.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @return array The normalized response.
     */
    public function ticker(string $contract): array
    {
        return $this->get(static::PATH_TICKER, ['contractName' => strtoupper($contract)]);
    }

    /**
     * The index price, the mark price and the funding rates of a contract.
     *
     * Security: None.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param int|null $limit Default 100, maximum 1000.
     * @return array The normalized response.
     */
    public function index(string $contract, $limit = null): array
    {
        return $this->get(static::PATH_INDEX, ['contractName' => strtoupper($contract), 'limit' => $limit]);
    }

    /**
     * The K-lines of a contract.
     *
     * Security: None.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param string $interval One of Enums::FUTURES_INTERVALS.
     * @param int|null $limit Default 100, maximum 300.
     * @param int|null $start A start timestamp in milliseconds.
     * @param int|null $end An end timestamp in milliseconds.
     * @return array The normalized response.
     */
    public function klines(string $contract, string $interval = '1min', $limit = null, $start = null, $end = null): array
    {
        return $this->get(static::PATH_KLINES, [
            'contractName' => strtoupper($contract),
            'interval' => $interval,
            'limit' => $limit,
            'startTime' => $start,
            'endTime' => $end,
        ]);
    }

    /**
     * Places an order.
     *
     * Giving $tif sets the order type to LIMIT, as the endpoint does.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param string $side Enums::SIDE_BUY or Enums::SIDE_SELL.
     * @param string $action Enums::OPEN or Enums::CLOSE.
     * @param string|float $volume The quantity; for a market order, the value.
     * @param string|float|null $price The price, required for a LIMIT order.
     * @param string $type Enums::TYPE_LIMIT or Enums::TYPE_MARKET.
     * @param int $position Enums::POSITION_CROSS or Enums::POSITION_ISOLATED.
     * @param string|null $tif One of Enums::TIME_IN_FORCE.
     * @param string|null $client_id A client order id under 32 characters.
     * @param array $extra Any further field the endpoint accepts.
     * @return array The normalized response.
     */
    public function order(string $contract, string $side, string $action, $volume, $price = null, string $type = Enums::TYPE_LIMIT, int $position = Enums::POSITION_CROSS, $tif = null, $client_id = null, array $extra = []): array
    {
        $data = [
            'contractName' => strtoupper($contract),
            'volume' => (string)$volume,
            'type' => $tif ? Enums::TYPE_LIMIT : strtoupper($type),
            'side' => strtoupper($side),
            'open' => strtoupper($action),
            'positionType' => (int)$position,
        ];
        if ($price !== null && $price !== '')
            $data['price'] = (string)$price;
        if ($tif)
            $data['timeInForce'] = strtoupper($tif);
        if ($client_id !== null && $client_id !== '')
            $data['clientOrderId'] = (string)$client_id;
        return $this->post(static::PATH_ORDER, array_merge($data, $extra));
    }

    /**
     * Places a conditional order: a stop loss, a take profit, a buy on the
     * rise or a sell on the dip.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param string $side Enums::SIDE_BUY or Enums::SIDE_SELL.
     * @param string $action Enums::OPEN or Enums::CLOSE.
     * @param string|float $volume The quantity; for a market order, the value.
     * @param string|float $price The order price.
     * @param int $trigger One of Enums::TRIGGER_TYPES.
     * @param string|float $trigger_price The price that triggers the order.
     * @param string $type Enums::TYPE_LIMIT or Enums::TYPE_MARKET.
     * @param int $position Enums::POSITION_CROSS or Enums::POSITION_ISOLATED.
     * @param string|null $client_id A client order id under 32 characters.
     * @param array $extra Any further field the endpoint accepts.
     * @return array The normalized response.
     */
    public function condition_order(string $contract, string $side, string $action, $volume, $price, int $trigger, $trigger_price, string $type = Enums::TYPE_LIMIT, int $position = Enums::POSITION_CROSS, $client_id = null, array $extra = []): array
    {
        $data = [
            'contractName' => strtoupper($contract),
            'price' => (string)$price,
            'volume' => (string)$volume,
            'type' => strtoupper($type),
            'side' => strtoupper($side),
            'positionType' => (int)$position,
            'open' => strtoupper($action),
            'triggerType' => (string)$trigger,
            'triggerPrice' => (string)$trigger_price,
        ];
        if ($client_id !== null && $client_id !== '')
            $data['clientOrderId'] = (string)$client_id;
        return $this->post(static::PATH_CONDITION_ORDER, array_merge($data, $extra));
    }

    /**
     * Cancels an order.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param string|int $order_id The order id.
     * @return array The normalized response.
     */
    public function cancel(string $contract, $order_id): array
    {
        return $this->post(static::PATH_CANCEL, [
            'contractName' => strtoupper($contract),
            'orderId' => (string)$order_id,
        ]);
    }

    /**
     * Cancels a conditional order.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param string|int $order_id The order id.
     * @param string|int $client_id The client order id, 0 when there is none.
     * @return array The normalized response.
     */
    public function cancel_trigger(string $contract, $order_id, $client_id = 0): array
    {
        return $this->post(static::PATH_CANCEL_TRIGGER, [
            'contractName' => strtoupper($contract),
            'orderId' => (string)$order_id,
            'clientOrderId' => (string)$client_id,
        ]);
    }

    /**
     * Reads one order, with its fills.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param string|int $order_id The order id.
     * @param string|int $client_id The client order id, 0 when there is none.
     * @return array The normalized response.
     */
    public function order_query(string $contract, $order_id, $client_id = 0): array
    {
        return $this->get(static::PATH_ORDER, [
            'contractName' => strtoupper($contract),
            'orderId' => (string)$order_id,
            'clientOrderId' => (string)$client_id,
        ], static::AUTH_TRADE);
    }

    /**
     * The orders of a contract that are still working.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @return array The normalized response.
     */
    public function open_orders(string $contract): array
    {
        return $this->get(static::PATH_OPEN_ORDERS, ['contractName' => strtoupper($contract)], static::AUTH_TRADE);
    }

    /**
     * The orders of a contract that are done, newest first.
     *
     * This endpoint is a POST even though it only reads.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param int|null $limit Default 100, maximum 1000.
     * @param int|string|null $from The record to start from.
     * @return array The normalized response.
     */
    public function order_history(string $contract, $limit = null, $from = null): array
    {
        $data = ['contractName' => strtoupper($contract)];
        if ($limit !== null) $data['limit'] = (string)$limit;
        if ($from !== null) $data['fromId'] = (int)$from;
        return $this->post(static::PATH_ORDER_HISTORICAL, $data);
    }

    /**
     * Your own trades on a contract.
     *
     * Security: TRADE.
     *
     * @param string $contract An uppercase contract name, e.g. 'E-BTC-USDT'.
     * @param int|null $limit Default 100, maximum 1000.
     * @param int|string|null $from The tradeId to start from.
     * @return array The normalized response.
     */
    public function my_trades(string $contract, $limit = null, $from = null): array
    {
        return $this->get(static::PATH_MY_TRADES, [
            'contractName' => strtoupper($contract),
            'limit' => $limit,
            'fromId' => $from,
        ], static::AUTH_TRADE);
    }

    /**
     * Switches the position mode of a contract between one-way and hedged.
     *
     * Security: TRADE.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param int $model Enums::POSITION_MODEL_BOTH or Enums::POSITION_MODEL_HEDGED.
     * @return array The normalized response.
     */
    public function position_model(string $contract, int $model): array
    {
        return $this->post(static::PATH_POSITION_MODEL, [
            'contractName' => strtoupper($contract),
            'positionModel' => (int)$model,
        ]);
    }

    /**
     * Switches the margin mode of a contract between cross and isolated.
     *
     * Security: TRADE.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param int $model Enums::MARGIN_CROSS or Enums::MARGIN_ISOLATED.
     * @return array The normalized response.
     */
    public function margin_model(string $contract, int $model): array
    {
        return $this->post(static::PATH_MARGIN_MODEL, [
            'contractName' => strtoupper($contract),
            'marginModel' => (int)$model,
        ]);
    }

    /**
     * Changes the leverage of a contract.
     *
     * Security: TRADE.
     *
     * @param string $contract A contract name, e.g. 'E-BTC-USDT'.
     * @param int $leverage The leverage to set.
     * @return array The normalized response.
     */
    public function leverage(string $contract, int $leverage): array
    {
        return $this->post(static::PATH_LEVER, [
            'contractName' => strtoupper($contract),
            'nowLevel' => (int)$leverage,
        ]);
    }

    /**
     * The positions that are open, page by page.
     *
     * This endpoint is a POST even though it only reads.
     *
     * Security: TRADE.
     *
     * @param string|null $contract A contract name, or null for all of them.
     * @param int $limit How many rows to return, default 10.
     * @param int $page Which page to return, default 1.
     * @return array The normalized response.
     */
    public function positions($contract = null, int $limit = 10, int $page = 1): array
    {
        $data = ['limit' => (int)$limit, 'page' => (int)$page];
        if ($contract !== null && $contract !== '')
            $data['contractName'] = strtoupper($contract);
        return $this->post(static::PATH_POSITION_LIST, $data);
    }
}
