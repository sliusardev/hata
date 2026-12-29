<?php

namespace Hata\Payments;

/**
 * For a provider that makes a receipt of the goods: it is given the lines in `AttemptRequest::$lines`, `capture()` and
 * `refund()` where the gateway's switch is on (`PaymentGateway::sendsLines()`). Any other provider gets none.
 */
interface TakesReceiptLines {}
