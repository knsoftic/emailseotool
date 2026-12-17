<?php

namespace App\Services\Mail;

use RuntimeException;

/**
 * The mail server could not be reached or refused a request. The message is
 * written for the admin (it is shown in the panel).
 */
class MailServerException extends RuntimeException {}
