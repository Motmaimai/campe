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

    public function __construct(
        private readonly Container $container,
        private readonly PaymentSettingsService $settings,
    ) {}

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
        // Settings saved in the admin override .env for this gateway.
        $config = array_replace($config, $this->settings->configFor($key));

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
        $enabled = $this->settings->enabledFor($this->gatewayKeyFor($method)) ?? (bool) config("campe.payments.methods.{$method->value}.enabled");

        if (! $enabled) {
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

    /** How long a booking paid with this method holds inventory while waiting for payment. */
    public function holdMinutes(PaymentMethod $method): int
    {
        $key = $method === PaymentMethod::VietQr && ! $this->confirmsAutomatically($method) ? 'vietqr_manual' : $method->value;

        return (int) config("campe.reservations.hold_minutes.{$key}", 30);
    }

    /** How long a prepaid drink order waits for payment before it is cancelled. */
    public function orderPaymentWindowMinutes(PaymentMethod $method): int
    {
        return (int) ($this->confirmsAutomatically($method)
            ? config('campe.orders.online_payment_window_minutes')
            : config('campe.orders.manual_payment_window_minutes'));
    }

    /** @return list<PaymentMethod> */
    public function availableMethods(): array
    {
        return array_values(array_filter(PaymentMethod::cases(), fn (PaymentMethod $m): bool => $this->isAvailable($m)));
    }
}
