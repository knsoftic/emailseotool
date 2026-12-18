<?php

namespace App\Support\Xlsx;

use RuntimeException;

/** An .xlsx file that cannot be read; the message is shown to the user. */
class XlsxException extends RuntimeException {}
