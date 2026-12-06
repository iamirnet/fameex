<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 */

namespace iAmirNet\FameEX\Exceptions;

class FameEXException extends \RuntimeException
{
    /**
     * @var array The normalized response this exception was built from.
     */
    public $response = [];

    /**
     * @var string|null The FameEX tag of the return code, when there is one.
     */
    public $tag = null;

    /**
     * Builds an exception out of a normalized response.
     *
     * @param array $response A response as Client::normalize() returns it.
     * @return static
     */
    public static function of(array $response)
    {
        $message = isset($response['message']) && $response['message'] ? $response['message'] : 'The FameEX request failed.';
        $exception = new static((string)$message, (int)(isset($response['code']) ? $response['code'] : 0));
        $exception->response = $response;
        $exception->tag = isset($response['tag']) ? $response['tag'] : null;
        return $exception;
    }
}
