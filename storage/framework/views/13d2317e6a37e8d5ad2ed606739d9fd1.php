<?php
    $labels=[
        'received'=>['Awaiting confirmation','নিশ্চিতকরণের অপেক্ষায়'], 'processing'=>['Preparing your order','অর্ডার প্রস্তুত হচ্ছে'],
        'confirmed'=>['Confirmed','নিশ্চিত'], 'approved'=>['Approved','অনুমোদিত'], 'cancelled'=>['Cancelled','বাতিল'],
        'returned'=>['Returned to store','স্টোরে ফেরত এসেছে'], 'return_processed'=>['Return processed','রিটার্ন সম্পন্ন'],
        'pending'=>['Pending','অপেক্ষমাণ'], 'ready'=>['Ready for delivery','ডেলিভারির জন্য প্রস্তুত'],
        'packed'=>['Packed','প্যাক করা হয়েছে'], 'shipped'=>['On the way','পথে আছে'], 'failed'=>['Delivery unsuccessful','ডেলিভারি সফল হয়নি'],
        'delivered'=>['Delivered','ডেলিভারি হয়েছে'], 'posted'=>['Return processed','রিটার্ন সম্পন্ন'], 'rejected'=>['Rejected','প্রত্যাখ্যাত'],
    ];
    $label=$labels[$status]??[$status,$status];
?>
<span class="ec-tag" data-order-state="<?php echo e($status); ?>"><?php echo e(t(...$label)); ?></span>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\public\ecommerce\account\status.blade.php ENDPATH**/ ?>