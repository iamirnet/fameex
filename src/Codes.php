<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * The return codes FameEX documents for the spot and futures OpenAPI. The
 * server sends them negative (-1021) while the reference table lists them
 * positive (1021), so every lookup here is done on the absolute value.
 */

namespace iAmirNet\FameEX;

use iAmirNet\Exchange\Contracts\Codes as Contract;

class Codes implements Contract
{
    /**
     * @var array code => [tag, message, cause]
     */
    const CODES = [
        1000 => ['UNKNOWN', 'An unknown error occurred while processing the request', 'An unknown error occurred while processing the request'],
        1001 => ['DISCONNECTED', 'Internal error; unable to process your request. Please try again', 'Internal error; unable to process your request'],
        1002 => ['UNAUTHORIZED', 'You do not have permission to execute this request. The request requires an API Key', 'The request header is missing X-CH-APIKEY'],
        1003 => ['TOO_MANY_REQUESTS', 'The request is too frequent and exceeds the limit', 'The request is too frequent and exceeds the limit'],
        1004 => ['NO_THIS_COMPANY', 'You do not have permission to execute this request. User does not exist', 'The user does not exist'],
        1006 => ['UNEXPECTED_RESP', 'The received message does not conform to the preset format, and the order status is unknown', 'The order status is unknown'],
        1007 => ['TIMEOUT', 'Timeout waiting for backend server response. Sending status unknown; execution status unknown', 'Request timeout'],
        1014 => ['UNKNOWN_ORDER_COMPOSITION', 'Unsupported order combination', 'The order combination does not exist or is incorrect'],
        1015 => ['TOO_MANY_ORDERS', 'Too many orders. Please reduce the number of your orders', 'The order quantity exceeds the maximum limit'],
        1016 => ['SERVICE_SHUTTING_DOWN', 'Server offline', 'The server is offline and the interface is unavailable'],
        1017 => ['NO_CONTENT_TYPE', 'Attach Content-Type in all request headers and set it to application/json', 'The request header is missing Content-Type'],
        1020 => ['UNSUPPORTED_OPERATION', 'This operation is not supported', 'An incorrect request operation was made'],
        1021 => ['INVALID_TIMESTAMP', 'Invalid timestamp, the time offset is too large', 'The client time is more than one second ahead of the server, or older than the receive window'],
        1022 => ['INVALID_SIGNATURE', 'Invalid signature', 'Signature verification failed'],
        1023 => ['UNAUTHORIZED', 'You do not have permission to execute this request. The request requires a timestamp', 'The request header is missing X-CH-TS'],
        1024 => ['UNAUTHORIZED', 'You do not have permission to execute this request. The request requires a sign', 'The request header is missing X-CH-SIGN'],
        1100 => ['ILLEGAL_CHARS', 'Issue in the request content', 'Issue in the request content'],
        1101 => ['TOO_MANY_PARAMETERS', 'Too many parameters sent', 'The parameter content is too large or duplicate parameter values were detected'],
        1102 => ['MANDATORY_PARAM_EMPTY_OR_MALFORMED', 'Mandatory parameter was not sent, is empty, or has an incorrect format', 'A required parameter is missing or malformed'],
        1103 => ['UNKNOWN_PARAM', 'An unknown parameter was sent', 'The parameter content or format is incorrect; check the fields for spaces'],
        1104 => ['UNREAD_PARAMETERS', 'Not all sent parameters were read', 'Not all sent parameters were read'],
        1105 => ['PARAM_EMPTY', 'Parameter is empty', 'A required parameter is empty'],
        1106 => ['PARAM_NOT_REQUIRED', 'This parameter does not need to be sent', 'The parameter does not need to be sent'],
        1111 => ['BAD_PRECISION', 'The precision exceeds the maximum value defined for this asset', 'The precision exceeds the maximum value defined for this asset'],
        1112 => ['NO_DEPTH', 'There are no open orders for the trading pair', 'The order to be canceled does not exist'],
        1116 => ['INVALID_ORDER_TYPE', 'Invalid order type', 'Invalid order type'],
        1117 => ['INVALID_SIDE', 'Invalid buy/sell direction', 'Invalid buy/sell direction'],
        1121 => ['BAD_SYMBOL', 'Invalid contract', 'Incorrect trading pair name or contract name'],
        1136 => ['ORDER_QUANTITY_TOO_SMALL', 'The order quantity is less than the minimum value', 'The order quantity is less than the minimum value'],
        1138 => ['ORDER_PRICE_WAVE_EXCEED', 'The order price exceeds the allowed range', 'The order price exceeds the allowed range'],
        1139 => ['ORDER_NOT_SUPPORT_MARKET', 'This trading pair does not support market orders', 'This trading pair does not support market orders'],
        1145 => ['ORDER_NOT_SUPPORT_CANCELLATION', 'The order status does not allow cancellation', 'The order cannot be canceled'],
        1147 => ['PRICE_VOLUME_PRESION_ERROR', 'Price or quantity precision exceeds the maximum limit', 'The order price or quantity exceeds the maximum limit'],
        2013 => ['NO_SUCH_ORDER', 'The order does not exist', 'The order does not exist'],
        2015 => ['REJECTED_API_KEY', 'Invalid API key, IP, or operation permission', 'Signature or IP verification failed'],
        2016 => ['EXCHANGE_LOCK', 'Trading is frozen', "The user's trading is frozen"],
        2017 => ['BALANCE_NOT_ENOUGH', 'Insufficient balance', 'The account has an insufficient balance'],
        2100 => ['PARAM_ERROR', 'Parameter issue', 'Parameter input error'],
        2200 => ['ORDER_CREATE_FAILS', 'Illegal IP', 'Not a trusted IP'],
        35 => ['ORDER_FORBIDDEN', 'Order placement is prohibited', "The user's trading may be restricted"],
    ];

    /**
     * Codes that say the request never reached the matching engine in a known
     * state: the caller must confirm the outcome instead of retrying blindly.
     */
    const UNKNOWN_STATE = [1006, 1007];

    /**
     * Codes that mean the caller is sending too fast.
     */
    const RATE_LIMITED = [1003];

    /**
     * Codes that mean the credentials, signature, timestamp or IP were refused.
     */
    const AUTH_FAILED = [1002, 1021, 1022, 1023, 1024, 2015, 2200];

    /**
     * Returns the tag of a return code, e.g. 'INVALID_SIGNATURE'.
     *
     * @param int|string $code The code as the server sent it.
     * @return string|null The tag, or null for a code outside the table.
     */
    public static function tag($code)
    {
        $row = static::row($code);
        return $row ? $row[0] : null;
    }

    /**
     * Returns the documented message of a return code.
     *
     * @param int|string $code The code as the server sent it.
     * @return string|null The message, or null for a code outside the table.
     */
    public static function message($code)
    {
        $row = static::row($code);
        return $row ? $row[1] : null;
    }

    /**
     * Returns the documented cause of a return code.
     *
     * @param int|string $code The code as the server sent it.
     * @return string|null The cause, or null for a code outside the table.
     */
    public static function cause($code)
    {
        $row = static::row($code);
        return $row ? $row[2] : null;
    }

    /**
     * Returns the whole row of a return code.
     *
     * @param int|string $code The code as the server sent it.
     * @return array|null [tag, message, cause] or null when unknown.
     */
    public static function row($code)
    {
        $key = abs((int)$code);
        return isset(static::CODES[$key]) ? static::CODES[$key] : null;
    }

    /**
     * Tells whether a code leaves the order in an unknown state.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_unknown_state($code): bool
    {
        return in_array(abs((int)$code), static::UNKNOWN_STATE, true);
    }

    /**
     * Tells whether a code means the access frequency limit was hit.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_rate_limited($code): bool
    {
        return in_array(abs((int)$code), static::RATE_LIMITED, true);
    }

    /**
     * Tells whether a code means authentication itself was refused.
     *
     * @param int|string $code The code as the server sent it.
     * @return bool
     */
    public static function is_auth_failed($code): bool
    {
        return in_array(abs((int)$code), static::AUTH_FAILED, true);
    }
}
