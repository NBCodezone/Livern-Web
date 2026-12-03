<?php

namespace App\Services;

use RuntimeException;

/** Nami's signing keys could not be loaded: the webhook answers 503 so Nami retries later. */
class NamiKeysUnavailable extends RuntimeException {}
