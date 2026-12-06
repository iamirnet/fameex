<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The enumeration values FameEX documents for spot and futures, plus the
 * conversions the two sides of the API need: REST uses intervals such as
 * '1min' while the spot websocket uses '1m', and futures order details come
 * back with a numeric timeInForce.
 */

namespace iAmirNet\FameEX;

class Enums
{
    const SIDE_BUY = 'BUY';
    const SIDE_SELL = 'SELL';
    const SIDES = [self::SIDE_BUY, self::SIDE_SELL];

    const TYPE_LIMIT = 'LIMIT';
    const TYPE_MARKET = 'MARKET';
    const TYPES = [self::TYPE_LIMIT, self::TYPE_MARKET];

    /**
     * Position direction of a futures order.
     */
    const OPEN = 'OPEN';
    const CLOSE = 'CLOSE';
    const ACTIONS = [self::OPEN, self::CLOSE];

    const TIF_IOC = 'IOC';
    const TIF_FOK = 'FOK';
    const TIF_POST_ONLY = 'POST_ONLY';
    const TIME_IN_FORCE = [self::TIF_IOC, self::TIF_FOK, self::TIF_POST_ONLY];

    /**
     * The numeric timeInForce futures order details return.
     */
    const TIME_IN_FORCE_CODES = [
        1 => 'LIMIT',
        2 => 'MARKET',
        3 => 'IOC',
        4 => 'FOK',
        5 => 'POST_ONLY',
    ];

    /**
     * Position type of a futures order: cross or isolated margin.
     */
    const POSITION_CROSS = 1;
    const POSITION_ISOLATED = 2;
    const POSITION_TYPES = [self::POSITION_CROSS, self::POSITION_ISOLATED];

    /**
     * Account position mode.
     */
    const POSITION_MODEL_BOTH = 1;
    const POSITION_MODEL_HEDGED = 2;
    const POSITION_MODELS = [self::POSITION_MODEL_BOTH, self::POSITION_MODEL_HEDGED];

    /**
     * Account margin mode.
     */
    const MARGIN_CROSS = 1;
    const MARGIN_ISOLATED = 2;
    const MARGIN_MODELS = [self::MARGIN_CROSS, self::MARGIN_ISOLATED];

    /**
     * Condition of a futures conditional order.
     */
    const TRIGGER_STOP_LOSS = 1;
    const TRIGGER_TAKE_PROFIT = 2;
    const TRIGGER_BUY_ON_RISE = 3;
    const TRIGGER_SELL_ON_DIP = 4;
    const TRIGGER_TYPES = [self::TRIGGER_STOP_LOSS, self::TRIGGER_TAKE_PROFIT, self::TRIGGER_BUY_ON_RISE, self::TRIGGER_SELL_ON_DIP];

    /**
     * Spot order status, as the spot endpoints spell it.
     */
    const SPOT_STATUSES = [
        'New Order', 'Partially Filled', 'Filled', 'Cancelled',
        'To be Cancelled', 'Partially Filled/Cancelled', 'REJECTED',
    ];

    /**
     * Futures order status, as the futures endpoints spell it.
     */
    const FUTURES_STATUSES = ['NEW', 'PARTIALLY_FILLED', 'FILLED', 'CANCELED', 'REJECTED'];

    /**
     * Statuses that mean the order is no longer working.
     */
    const CLOSED_STATUSES = [
        'Filled', 'Cancelled', 'Partially Filled/Cancelled', 'REJECTED',
        'FILLED', 'CANCELED',
    ];

    /**
     * K-line intervals the spot REST endpoint accepts.
     */
    const SPOT_INTERVALS = ['1min', '5min', '15min', '30min', '60min', '1day', '1week', '1month'];

    /**
     * K-line intervals the futures REST endpoint accepts.
     */
    const FUTURES_INTERVALS = ['1min', '5min', '15min', '30min', '1h', '1day', '1week', '1month'];

    /**
     * K-line interval suffixes the spot websocket accepts.
     */
    const WS_INTERVALS = [
        '1s',
        '1m', '3m', '5m', '15m', '30m',
        '1h', '2h', '4h', '6h', '8h', '12h',
        '1d', '3d', '1w', '1M',
    ];

    /**
     * REST interval => spot websocket interval.
     */
    const WS_INTERVAL_MAP = [
        '1min' => '1m',
        '3min' => '3m',
        '5min' => '5m',
        '15min' => '15m',
        '30min' => '30m',
        '60min' => '1h',
        '1h' => '1h',
        '2h' => '2h',
        '4h' => '4h',
        '6h' => '6h',
        '8h' => '8h',
        '12h' => '12h',
        '1day' => '1d',
        '3day' => '3d',
        '1week' => '1w',
        '1month' => '1M',
    ];

    /**
     * Converts a REST interval to the suffix the spot websocket channels use.
     *
     * @param string $interval A REST interval such as '60min', or a websocket
     *                         suffix such as '1h', which is returned as is.
     * @return string The websocket suffix.
     */
    public static function ws_interval(string $interval): string
    {
        $key = trim($interval);
        if (isset(static::WS_INTERVAL_MAP[$key]))
            return static::WS_INTERVAL_MAP[$key];
        return in_array($key, static::WS_INTERVALS, true) ? $key : $key;
    }

    /**
     * Reads the numeric timeInForce of a futures order.
     *
     * @param int|string|null $code The value the endpoint returned.
     * @return string|null The name, or null when the code is unknown.
     */
    public static function time_in_force($code = null)
    {
        $key = (int)$code;
        return isset(static::TIME_IN_FORCE_CODES[$key]) ? static::TIME_IN_FORCE_CODES[$key] : null;
    }

    /**
     * Tells whether an order status means the order is no longer working.
     *
     * @param string|null $status The status the endpoint returned.
     * @return bool
     */
    public static function is_closed($status): bool
    {
        return in_array((string)$status, static::CLOSED_STATUSES, true);
    }
}
