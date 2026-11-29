<?php

namespace App\Services\Billing;

use RuntimeException;

/**
 * v0.27.1 — kegagalan bisnis saat menyetel biaya langganan (mis. mencoba
 * mengubah tagihan yang sudah masuk invoice). Pesan user-facing Indonesia.
 */
class SubscriptionFeeException extends RuntimeException {}
