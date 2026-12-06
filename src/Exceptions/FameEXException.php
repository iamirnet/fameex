<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2026. Powered by iamir.net
 *
 * A failed FameEX call, so that a caller can catch this exchange alone. The
 * response, the tag and the builder come from the shared exception.
 */

namespace iAmirNet\FameEX\Exceptions;

use iAmirNet\Exchange\Exceptions\ExchangeException;

class FameEXException extends ExchangeException
{
}
