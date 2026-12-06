<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * Shortcuts, in the shape iAmirNet\Curl uses: one function per client, each
 * guarded so that an application may declare its own.
 */

// Check if the 'i_fameex_spot' function already exists before declaring it
if ( !function_exists('i_fameex_spot'))
{
    /**
     * Builds a spot REST client.
     *
     * @param string|null $key The API key, for TRADE and USER_DATA endpoints.
     * @param string|null $secret The API secret.
     * @param array $config Any public property of the client, by name.
     *
     * @return \iAmirNet\FameEX\Spot
     */
    function i_fameex_spot($key = null, $secret = null, array $config = [])
    {
        return \iAmirNet\FameEX\Spot::init($key, $secret, $config);
    }
}

// Check if the 'i_fameex_futures' function already exists before declaring it
if ( !function_exists('i_fameex_futures'))
{
    /**
     * Builds a contract (futures) REST client.
     *
     * @param string|null $key The API key, for TRADE endpoints.
     * @param string|null $secret The API secret.
     * @param array $config Any public property of the client, by name.
     *
     * @return \iAmirNet\FameEX\Futures
     */
    function i_fameex_futures($key = null, $secret = null, array $config = [])
    {
        return \iAmirNet\FameEX\Futures::init($key, $secret, $config);
    }
}

// Check if the 'i_fameex_spot_ws' function already exists before declaring it
if ( !function_exists('i_fameex_spot_ws'))
{
    /**
     * Builds the spot market stream.
     *
     * @param array $config Any public property of the stream, by name.
     *
     * @return \iAmirNet\FameEX\WebSocket\Spot
     */
    function i_fameex_spot_ws(array $config = [])
    {
        return \iAmirNet\FameEX\WebSocket\Spot::init($config);
    }
}

// Check if the 'i_fameex_futures_ws' function already exists before declaring it
if ( !function_exists('i_fameex_futures_ws'))
{
    /**
     * Builds the contract market stream.
     *
     * @param array $config Any public property of the stream, by name.
     *
     * @return \iAmirNet\FameEX\WebSocket\Futures
     */
    function i_fameex_futures_ws(array $config = [])
    {
        return \iAmirNet\FameEX\WebSocket\Futures::init($config);
    }
}

// Check if the 'i_fameex_code' function already exists before declaring it
if ( !function_exists('i_fameex_code'))
{
    /**
     * Reads a FameEX return code, e.g. -1022.
     *
     * @param int|string $code The code the server sent.
     *
     * @return array ['tag' => string|null, 'message' => string|null, 'cause' => string|null]
     */
    function i_fameex_code($code)
    {
        return [
            'tag' => \iAmirNet\FameEX\Codes::tag($code),
            'message' => \iAmirNet\FameEX\Codes::message($code),
            'cause' => \iAmirNet\FameEX\Codes::cause($code),
        ];
    }
}
