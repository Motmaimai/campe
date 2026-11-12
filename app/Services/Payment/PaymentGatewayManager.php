<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\PaymentException;
use App\Services\Payment\Contracts\PaymentGateway;
use Illuminate\Contracts\Container\Container;

/** Resolves gateway adapters from config/campe.php. */
final class PaymentGatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function __construct(private readonly Container $container) {}

    public function gateway(string $key): PaymentGateway
    {
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $config = config("campe.payments.gateways.{$key}");

        if (! is_array($config) || ! isset($config['driver'])) {
            throw new PaymentException("Unknown payment gateway [{$key}].");
        }

        $driver = $config['driver'];
        unset($config['driver']);

        /** @var PaymentGateway $gateway */
        $gateway = $this->container->make($driver, ['config' => $config]);

        return $this->resolved[$key] = $gateway;
    }

    public function gatewayKeyFor(PaymentMethod $method): string
    {
        return (string) config("campe.payments.methods.{$method->value}.gateway");
    }

    public function gatewayFor(PaymentMethod $method): PaymentGateway
    {
        if (! $this->isAvailable($method)) {
            throw new PaymentException('This payment method is not available.');
        }

        return $this->gateway($this->gatewayKeyFor($method));
    }

    public function isAvailable(PaymentMethod $method): bool
    {
        if (! config("campe.payments.methods.{$method->value}.enabled")) {
            return false;
        }

        try {
            return $this->gateway($this->gatewayKeyFor($method))->isConfigured();
        } catch (PaymentException) {
            return false;
        }
    }

    /** Whether the provider notifies us of the outcome (so a short payment window is realistic). */
    public function confirmsAutomatically(PaymentMethod $method): bool
    {
        return $this->isAvailable($method) && $this->gateway($this->gatewayKeyFor($method))->supportsWebhooks();
    }

    /** @return list<PaymentMethod> */
    public function availableMethods(): array
    {
        return array_values(array_filter(PaymentMethod::cases(), fn (PaymentMethod $m): bool => $this->isAvailable($m)));
    }
}
