<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A discount code or promotion can no longer be applied (expired, used up, conditions changed). */
final class PromotionUnavailable extends DomainException {}
