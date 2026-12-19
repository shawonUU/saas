<?php
    $paymentStatus = (string) $payment->status;
    $paymentStatusTone = $paymentStatus === 'paid' ? 'good' : (in_array($paymentStatus, ['failed','cancelled','rejected'], true) ? 'bad' : 'wait');
    $paymentStatusLabel = match ($paymentStatus) {
        'paid' => t('Paid', 'পরিশোধিত'),
        'review' => t('Review required', 'যাচাই প্রয়োজন'),
        'failed' => t('Payment failed', 'পেমেন্ট ব্যর্থ'),
        'cancelled' => t('Cancelled', 'বাতিল'),
        'rejected' => t('Rejected', 'প্রত্যাখ্যাত'),
        default => $payment->kind === 'manual' ? t('Awaiting verification', 'যাচাইয়ের অপেক্ষায়') :
            (in_array($payment->gateway_status, ['starting','uncertain'], true) ? t('Awaiting gateway confirmation', 'গেটওয়ের নিশ্চিতকরণের অপেক্ষায়') : t('Awaiting payment', 'পেমেন্টের অপেক্ষায়')),
    };
?>
<span class="su-pill <?php echo e($paymentStatusTone); ?>"><?php echo e($paymentStatusLabel); ?></span>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/portals/partials/subscription-payment-status.blade.php ENDPATH**/ ?>