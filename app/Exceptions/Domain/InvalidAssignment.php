<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** Invalid role/branch assignment or a privilege-escalation attempt. */
final class InvalidAssignment extends DomainException {}
