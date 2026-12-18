<?php

namespace App\Services\Webmail;

use RuntimeException;

/**
 * A webmail problem with a message that can be shown to the user as it is
 * (the mail server did not answer, refused a command, a folder is missing...).
 */
class WebmailException extends RuntimeException {}
