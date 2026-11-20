<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** Menu prices changed between what the POS screen showed and checkout; the cart must be reviewed. */
final class PosPriceChanged extends DomainException {}
