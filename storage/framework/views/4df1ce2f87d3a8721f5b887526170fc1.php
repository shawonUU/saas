<?php $__env->startSection('content'); ?>

<div class="ret-page">

    <?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>

    <main class="workspace-content">

        
        <div class="ret-title">
            <div>
                <button
                    type="button"
                    class="ret-btn alt ret-mobile-nav"
                    data-ws-sidebar-toggle
                >
                    ☰
                </button>

                <h1><?php echo e(t('Order Details', 'অর্ডারের বিস্তারিত')); ?></h1>

                <p><?php echo e(t('Business workspace', 'বিজনেস ওয়ার্কস্পেস')); ?></p>
            </div>

            <div class="ret-actions">
                <a
                    href="<?php echo e(route('business.admin.dashboard')); ?>"
                    class="ret-btn alt"
                >
                    <?php echo e(t('Dashboard', 'ড্যাশবোর্ড')); ?>

                </a>
            </div>
        </div>

        
        <?php if(session('success')): ?>
            <div class="ret-toast">
                <?php echo e(session('success')); ?>

            </div>
        <?php endif; ?>

        <?php if($errors->any()): ?>
            <div class="ret-error">
                <?php echo e($errors->first()); ?>

            </div>
        <?php endif; ?>

        
        <?php if(!$order): ?>

            <div class="ret-card">

                <label>
                    <?php echo e(t('Select Order', 'অর্ডার নির্বাচন করুন')); ?>

                </label>

                <div class="ret-table-wrap">
                    <table class="ret-table">
                        <thead>
                            <tr>
                                <th><?php echo e(t('Order', 'অর্ডার')); ?></th>
                                <th><?php echo e(t('Date', 'তারিখ')); ?></th>
                                <th><?php echo e(t('Amount', 'টাকা')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php $__empty_1 = true; $__currentLoopData = $orders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $o): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <tr
                                    data-audit-table="orders"
                                    data-audit-id="<?php echo e($o->id); ?>"
                                >
                                    <td>
                                        <a href="<?php echo e(route('business.admin.sales.orders.show', ['order' => $o->id])); ?>">
                                            <?php echo e($o->order_no); ?>

                                        </a>
                                    </td>

                                    <td><?php echo e($o->created_at); ?></td>

                                    <td><?php echo e($o->total); ?></td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <tr>
                                    <td colspan="3">
                                        <?php echo e(t('No orders found', 'কোনো অর্ডার পাওয়া যায়নি')); ?>

                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>

        <?php else: ?>

            <?php
                $isPosted = $order->posting_status === 'posted';

                $hasPendingCancellation = $cancellations->contains(
                    'approval_status',
                    'Pending'
                );

                $canCancelOrder =
                    !$hasPendingCancellation
                    && $order->channel !== 'restaurant'
                    && $order->status === 'confirmed'
                    && (float) $order->paid === 0.0
                    && (float) $order->credited === 0.0
                    && in_array(
                        $order->delivery_status,
                        ['pending', 'packed'],
                        true
                    );

                $canViewPosReceipt =
                    $order->channel === 'pos'
                    && $isPosted
                    && $order->status === 'confirmed';

                $dueAmount = max(
                    0,
                    (float) $order->total
                    - (float) $order->paid
                    - (float) $order->credited
                );

                $showDueAmount =
                    !$order->approval_input || $isPosted;
            ?>

            
            <div class="ret-card">

                <div class="ret-grid">

                    
                    <div>
                        <strong><?php echo e($order->order_no); ?></strong>

                        <p>
                            <?php echo e(t('Location', 'লোকেশন')); ?>:

                            <?php if($orderBranch): ?>
                                <?php echo e($orderBranch); ?>


                                <?php if($orderWarehouse): ?>
                                    · <?php echo e($orderWarehouse); ?>

                                <?php endif; ?>
                            <?php else: ?>
                                <?php echo e(t('Legacy / unallocated', 'পুরোনো / অনির্ধারিত')); ?>

                            <?php endif; ?>
                        </p>

                        <p>
                            <?php echo e(t('Channel', 'চ্যানেল')); ?>:
                            <?php echo e($order->channel); ?>

                        </p>

                        <p>
                            <?php echo e(t('Status', 'অবস্থা')); ?>:
                            <?php echo e($order->status); ?>

                        </p>

                        <?php if($order->approval_input): ?>

                            <p>
                                <?php echo e(t('Approval', 'অনুমোদন')); ?>:
                                <?php echo e($order->approval_status); ?>


                                ·

                                <?php echo e(t('Posting', 'পোস্টিং')); ?>:
                                <?php echo e($order->posting_status); ?>

                            </p>

                            <?php if (! ($isPosted)): ?>
                                <p>
                                    <?php echo e(t(
                                        'Not posted. Do not collect payment or deliver goods.',
                                        'পোস্ট হয়নি। পেমেন্ট গ্রহণ বা পণ্য হস্তান্তর করবেন না।'
                                    )); ?>

                                </p>
                            <?php endif; ?>

                        <?php endif; ?>
                    </div>

                    
                    <div>
                        <strong>
                            <?php echo e($order->customer_name); ?>

                        </strong>

                        <p><?php echo e($order->customer_phone); ?></p>
                        <p><?php echo e($order->customer_address); ?></p>
                    </div>

                    
                    <div>
                        <strong>
                            <?php echo e(t('Amount', 'পরিমাণ')); ?>:
                            <?php echo e($order->total); ?>

                        </strong>

                        <p>
                            <?php echo e(t('Paid', 'পরিশোধ')); ?>:
                            <?php echo e($order->paid); ?>

                        </p>

                        <p>
                            <?php echo e(t('Due', 'বকেয়া')); ?>:

                            <?php if($showDueAmount): ?>
                                <?php echo e(number_format($dueAmount, 2)); ?>

                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </p>
                    </div>

                </div>

                
                <div class="ret-table-wrap">
                    <table class="ret-table">

                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th><?php echo e(t('Item', 'পণ্য')); ?></th>
                                <th><?php echo e(t('Quantity', 'পরিমাণ')); ?></th>
                                <th><?php echo e(t('Price', 'মূল্য')); ?></th>
                                <th><?php echo e(t('Returned', 'রিটার্ন')); ?></th>
                                <th><?php echo e(t('Amount', 'টাকা')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php $__empty_1 = true; $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>

                                <tr>
                                    <td>
                                        <?php echo e($item->variant?->sku); ?>

                                    </td>

                                    <td>
                                        <?php echo e($item->name); ?>

                                    </td>

                                    <td>
                                        <?php echo e($item->quantity); ?>

                                    </td>

                                    <td>
                                        <?php echo e($item->price); ?>

                                    </td>

                                    <td>
                                        <?php echo e($item->returned_quantity); ?>

                                    </td>

                                    <td>
                                        <?php echo e($item->line_total); ?>

                                    </td>
                                </tr>

                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>

                                <tr>
                                    <td colspan="6">
                                        <?php echo e(t('No items found', 'কোনো পণ্য পাওয়া যায়নি')); ?>

                                    </td>
                                </tr>

                            <?php endif; ?>
                        </tbody>

                    </table>
                </div>

                
                <?php if($canCancelOrder): ?>

                    <form
                        method="POST"
                        action="<?php echo e(route('business.admin.sales.orders.cancel', ['order' => $order->id])); ?>"
                        onsubmit="return confirm('Submit cancellation? Stock and accounts reverse only after required approval. Continue?')"
                    >

                        <?php echo csrf_field(); ?>

                        <input
                            type="hidden"
                            name="branch_context_id"
                            value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>"
                        >

                        <input
                            type="hidden"
                            name="request_key"
                            value="<?php echo e(old('request_key', (string) \Illuminate\Support\Str::uuid())); ?>"
                        >

                        <button
                            type="submit"
                            class="ret-btn danger"
                        >
                            <?php echo e(t('Cancel Unpaid Order', 'অপরিশোধিত অর্ডার বাতিল')); ?>

                        </button>

                    </form>

                <?php endif; ?>

                
                <?php $__currentLoopData = $cancellations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $instruction): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>

                    <p>
                        <?php echo e(t('Cancellation request', 'বাতিল আবেদন')); ?>


                        #<?php echo e($instruction->id); ?>:

                        <?php echo e($instruction->approval_status); ?>


                        ·

                        <?php echo e($instruction->posting_status); ?>

                    </p>

                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                
                <?php if($canViewPosReceipt): ?>

                    <p>
                        <a
                            class="ret-btn alt"
                            href="<?php echo e(route('business.admin.sales.retail-pos.receipt', ['order' => $order->id])); ?>"
                        >
                            <?php echo e(t('View POS receipt', 'পস রসিদ দেখুন')); ?>

                        </a>
                    </p>

                <?php endif; ?>

                <hr class="ret-divider">

                
                <p>
                    Subtotal: <?php echo e($order->subtotal); ?>

                    |
                    Discount: <?php echo e($order->discount); ?>

                    |
                    Delivery: <?php echo e($order->shipping); ?>

                    |
                    Tax: <?php echo e($order->tax); ?>

                    |
                    Total: <?php echo e($order->total); ?>

                </p>

            </div>

        <?php endif; ?>

    </main>

</div>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/sales/orders/show.blade.php ENDPATH**/ ?>