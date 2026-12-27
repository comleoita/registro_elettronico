<?php

namespace App\Services\Google;

use RuntimeException;

/** Google ha rifiutato una singola operazione: le altre possono continuare. */
class ErroreGoogle extends RuntimeException {}
