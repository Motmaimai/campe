<?php

declare(strict_types=1);

use App\Enums\Payment\SepayEventResult;
use App\Services\Payment\SepayReconciliationService;
use App\Support\Money;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->unsignedBigInteger('sepay_amount')->nullable();
            $table->string('sepay_result', 24)->nullable();
            $table->index(['gateway', 'created_at'], 'payment_events_gateway_received_index');
        });

        DB::table('payment_events')
            ->leftJoin('payments', 'payments.id', '=', 'payment_events.payment_id')
            ->where('payment_events.gateway', 'vietqr')
            ->where('payment_events.event_id', 'like', 'sepay:%')
            ->select('payment_events.id', 'payment_events.payment_id', 'payment_events.type', 'payment_events.event_id',
                'payment_events.payload', 'payments.amount as expected_amount', 'payments.provider_reference')
            ->chunkById(500, function ($events): void {
                foreach ($events as $event) {
                    $payload = json_decode($event->payload, true);
                    $amount = SepayReconciliationService::incomingAmount(is_array($payload) ? $payload : []);
                    $referenceCode = $payload['referenceCode'] ?? null;
                    $reference = is_scalar($referenceCode) && filled($referenceCode) ? 'sepay:'.$referenceCode : $event->event_id;
                    $result = match (true) {
                        $event->type === 'ignored' => SepayEventResult::Ignored,
                        $event->payment_id === null => SepayEventResult::Unmatched,
                        $amount !== null && ! Money::of($amount)->equals(Money::of((string) $event->expected_amount)) => SepayEventResult::AmountMismatch,
                        $amount !== null && $reference === $event->provider_reference => SepayEventResult::Matched,
                        default => SepayEventResult::Review,
                    };

                    DB::table('payment_events')->where('id', $event->id)->update([
                        'sepay_amount' => $amount,
                        'sepay_result' => $result->value,
                    ]);
                }
            }, 'payment_events.id', 'id');
    }

    public function down(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropIndex('payment_events_gateway_received_index');
            $table->dropColumn(['sepay_amount', 'sepay_result']);
        });
    }
};
