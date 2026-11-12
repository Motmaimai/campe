<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** An admin setting (email template, Telegram channel, …) is not valid. */
final class InvalidConfiguration extends DomainException {}
