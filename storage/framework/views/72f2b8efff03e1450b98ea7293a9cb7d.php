<?php $__env->startSection('content'); ?>
<?php
$brand = app(\App\Services\Public\Business\Admin\Settings\Business\GeneralSettings\BrandingService::class);
$catalog = $variants->map(function($v) use($brand,$stocks){
    return [
        'id'=>$v->id,
        'name'=>$v->product->name,
        'sku'=>$v->sku,
        'productSku'=>$v->product->sku,'barcode'=>$v->barcode,'productBarcode'=>$v->product->barcode,
        'category'=>(string)$v->product->category_id,
        'variant'=>collect([$v->size?->name,$v->color?->name])->filter()->implode(' · '),
        'price'=>(float)$v->price,
        'stock'=>$v->product->track_stock?max(0,min((float)$v->stock,(float)($stocks[$v->id]??0))):null,
        'image'=>$brand->imageUrl($v->image_path?:$v->product->image_url)
    ];
})->values();
?>

<div class="ret-page pos-page business-admin-shell" id="pos-app">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.retail.pos.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay aria-hidden="true"></div>
<main class="workspace-content pos-workspace">

    <?php if($errors->any()): ?>
        <div class="ret-error" role="alert"><?php echo e($errors->first()); ?></div>
    <?php endif; ?>

    <div id="pos-alert" class="pos-alert" role="status" aria-live="polite" hidden></div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:5px">
        <a class="pos-secondary" href="<?php echo e(route('business.admin.dashboard',['business'=>request()->route('business')])); ?>">← <?php echo e(t('Dashboard','ড্যাশবোর্ড')); ?></a>
        <?php if(request()->attributes->get('available_branches',collect())->count()>1): ?>
        <form method="POST" action="<?php echo e(route('business.admin.branch-context.switch',['business'=>request()->route('business')])); ?>"><?php echo csrf_field(); ?>
            <select name="branch_id" aria-label="<?php echo e(t('Current branch','বর্তমান শাখা')); ?>" data-current="<?php echo e(request()->attributes->get('current_branch')?->id); ?>" data-confirm="<?php echo e(t('Switch branch? Hold your current cart first.','শাখা পরিবর্তন করবেন? আগে বর্তমান কার্ট হোল্ড করুন।')); ?>" onchange="if(confirm(this.dataset.confirm)){this.form.submit()}else{this.value=this.dataset.current}">
                <?php $__currentLoopData = request()->attributes->get('available_branches'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $location): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($location->id); ?>" <?php if((int)$location->id===(int)$warehouse->branch_id): echo 'selected'; endif; ?>><?php echo e($location->name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select><noscript><button type="submit"><?php echo e(t('Switch','বদলান')); ?></button></noscript>
        </form>
        <?php endif; ?>
    </div>
    <form id="pos-sale" method="POST" action="<?php echo e(route('business.admin.sales.retail-pos.store',['business'=>request()->route('business')])); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="branch_context_id" value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>">
        <input type="hidden" name="warehouse_id" value="<?php echo e($warehouse->id); ?>">
        <input type="hidden" name="request_key" value="<?php echo e(old('request_key',(string)\Illuminate\Support\Str::uuid())); ?>">

        <div class="ret-card" style="margin-bottom:8px"><strong><?php echo e(request()->attributes->get('current_branch')?->name); ?></strong> · <?php echo e($warehouse->name); ?> <?php if($warehouses->count()>1): ?><span> | <?php echo e(t('Switch warehouse (new cart)','গুদাম পরিবর্তন (নতুন কার্ট)')); ?>: <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $wh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?> <?php if($wh->id!==$warehouse->id): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.retail-pos.index',['business'=>request()->route('business'),'warehouse_id'=>$wh->id])); ?>" data-confirm="<?php echo e(t('Switch warehouse? Hold the current cart first.','গুদাম পরিবর্তন করবেন? আগে বর্তমান কার্ট হোল্ড করুন।')); ?>" onclick="return confirm(this.dataset.confirm)"><?php echo e($wh->name); ?></a> <?php endif; ?> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?> </span><?php endif; ?></div>
        <div class="pos-shell">

            
            <section class="pos-catalog pos-panel" aria-label="<?php echo e(t('Product catalog','পণ্যের তালিকা')); ?>">
                <div class="pos-section-head">
                    <div>
                        <h2><?php echo e(t('Product catalog','পণ্যের তালিকা')); ?></h2>
                        <span id="pos-result" class="pos-muted"></span>
                    </div>
                </div>

                
                <div class="pos-search">
                    <span aria-hidden="true">⌕</span>
                    <input id="pos-search" type="search" placeholder="<?php echo e(t('Search products, SKU or scan barcode…','পণ্য, SKU বা বারকোড স্ক্যান করুন…')); ?>" autocomplete="off">
                    <kbd>F2</kbd>
                </div>

                
                <div class="pos-filter" id="pos-categories">
                    <button type="button" class="pos-chip active" data-category="">
                        <?php echo e(t('All products','সব পণ্য')); ?>

                    </button>
                    <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $id=>$name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <button type="button" class="pos-chip" data-category="<?php echo e($id); ?>">
                            <?php echo e($name); ?>

                        </button>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>

                
                <div class="pos-filter pos-options">
                    <label>
                        <input type="checkbox" id="pos-stock-only">
                        <?php echo e(t('In stock only','শুধু স্টকে আছে')); ?>

                    </label>
                    <select id="pos-sort" aria-label="<?php echo e(t('Sort products','পণ্য সাজান')); ?>">
                        <option value="name"><?php echo e(t('Name A–Z','নাম অনুসারে')); ?></option>
                        <option value="low"><?php echo e(t('Price: low to high','দাম: কম থেকে বেশি')); ?></option>
                        <option value="high"><?php echo e(t('Price: high to low','দাম: বেশি থেকে কম')); ?></option>
                    </select>
                </div>

                
                <div class="pos-product-scroll" id="pos-product-scroll"><div class="pos-products" id="pos-products"></div>

                <button type="button" id="pos-more" class="pos-secondary pos-more" hidden>
                    <?php echo e(t('Show more products','আরও পণ্য দেখুন')); ?>

                </button></div>
            </section>

            
            <aside class="pos-cart pos-panel">
                <div class="pos-section-head">
                    <div>
                        <h2>
                            <?php echo e(t('Current sale','বর্তমান বিক্রয়')); ?>

                            <span id="pos-count" class="pos-count">0</span>
                        </h2>
                        <p class="pos-muted">
                            <?php echo e(t('Select items to start a new sale','বিক্রয় শুরু করতে পণ্য নির্বাচন করুন')); ?>

                        </p>
                    </div>
                    <button class="pos-text" id="pos-clear" type="button">
                        <?php echo e(t('Clear','মুছুন')); ?>

                    </button>
                </div>

                
                <div class="pos-customer">
                    <label for="pos-customer"><?php echo e(t('Customer','কাস্টমার')); ?></label>
                    <select name="customer_id" id="pos-customer">
                        <option value=""><?php echo e(t('Walk-in customer','সাধারণ কাস্টমার')); ?></option>
                        <?php $__currentLoopData = $customers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($c->id); ?>" <?php if(old('customer_id')==$c->id): echo 'selected'; endif; ?>>
                                <?php echo e($c->name); ?><?php echo e($c->phone?' · '.$c->phone:''); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <input name="customer_name" id="pos-guest" value="<?php echo e(old('customer_name')); ?>" maxlength="255" placeholder="<?php echo e(t('Guest name (optional)','কাস্টমারের নাম (ঐচ্ছিক)')); ?>">
                </div>

                
                <div id="pos-cart" class="pos-cart-lines"></div>

                
                <div class="pos-actions">
                    <button type="button" id="pos-hold" class="pos-secondary">
                        ▣ <?php echo e(t('Hold cart','কার্ট হোল্ড')); ?>

                    </button>
                    <button type="button" id="pos-resume" class="pos-secondary">
                        ↻ <?php echo e(t('Resume cart','কার্ট ফেরত আনুন')); ?>

                    </button>
                </div>

                
                <div class="pos-adjust">
                    <label>
                        <?php echo e(t('Discount (৳)','ছাড় (৳)')); ?>

                        <input type="number" min="0" step=".01" name="discount" value="<?php echo e(old('discount',0)); ?>">
                    </label>
                    <label>
                        <?php echo e(t('Coupon','কুপন')); ?>

                        <input name="coupon_code" value="<?php echo e(old('coupon_code')); ?>" maxlength="50" placeholder="<?php echo e(t('Code','কোড')); ?>">
                    </label>
                    <label class="pos-tax">
                        <?php echo e(t('Tax / VAT','কর / ভ্যাট')); ?>

                        <select name="tax_id">
                            <option value=""><?php echo e(t('No tax','কর নেই')); ?></option>
                            <?php $__currentLoopData = $taxes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tax): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($tax->id); ?>"
                                    data-rate="<?php echo e($tax->rate); ?>"
                                    data-inclusive="<?php echo e($tax->calculation_type==='inclusive'?'1':'0'); ?>"
                                    <?php if(old('tax_id')==$tax->id): echo 'selected'; endif; ?>>
                                    <?php echo e($tax->name); ?> · <?php echo e($tax->rate); ?>%
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </label>
                </div>

                
                <div class="pos-totals">
                    <div>
                        <span><?php echo e(t('Subtotal','সাবটোটাল')); ?></span>
                        <strong id="pos-subtotal">৳0.00</strong>
                    </div>
                    <div>
                        <span><?php echo e(t('Discount','ছাড়')); ?></span>
                        <strong id="pos-discount">৳0.00</strong>
                    </div>
                    <div>
                        <span><?php echo e(t('Tax / VAT','কর / ভ্যাট')); ?></span>
                        <strong id="pos-tax-total">৳0.00</strong>
                    </div>
                    <div class="pos-grand">
                        <span><?php echo e(t('Estimated total','আনুমানিক মোট')); ?></span>
                        <strong id="pos-total">৳0.00</strong>
                    </div>
                    <small id="pos-estimate">
                        <?php echo e(t('Final amount verified at checkout.','চেকআউটে চূড়ান্ত মূল্য যাচাই হবে।')); ?>

                    </small>
                </div>

                
                <button id="pos-checkout" type="button" class="pos-primary" disabled>
                    <?php echo e(t('Checkout','চেকআউট')); ?>

                    <span>→ F8</span>
                </button>
            </aside>
        </div>

        
        <dialog id="pos-dialog" class="pos-dialog">
            <div class="pos-section-head">
                <div>
                    <div class="pos-eyebrow"><?php echo e(t('FINAL CHECKOUT','চূড়ান্ত চেকআউট')); ?></div>
                    <h2><?php echo e(t('Receive payment','পেমেন্ট গ্রহণ')); ?></h2>
                </div>
                <button type="button" id="pos-close" class="pos-secondary" aria-label="<?php echo e(t('Close','বন্ধ')); ?>">×</button>
            </div>

            
            <div class="pos-payment-total">
                <span><?php echo e(t('Amount payable','পরিশোধযোগ্য')); ?></span>
                <strong id="pos-pay-total">৳0.00</strong>
            </div>

            <div class="pos-totals">
                <div>
                    <span><?php echo e(t('Discount','ছাড়')); ?></span>
                    <strong id="pos-pay-discount"></strong>
                </div>
                <div>
                    <span><?php echo e(t('Tax / VAT','কর / ভ্যাট')); ?></span>
                    <strong id="pos-pay-tax"></strong>
                </div>
            </div>

            <input type="hidden" name="expected_total" value="0">

            
            <div class="pos-payment-fields">
                <label>
                    <?php echo e(t('Payment type','পেমেন্ট ধরন')); ?>

                    <select name="payment_mode">
                        <option value="full"><?php echo e(t('Full payment','সম্পূর্ণ পেমেন্ট')); ?></option>
                        <option value="partial"><?php echo e(t('Partial payment','আংশিক পেমেন্ট')); ?></option>
                        <option value="due"><?php echo e(t('Pay later','বাকিতে বিক্রয়')); ?></option>
                    </select>
                </label>
                <label>
                    <?php echo e(t('Method','মাধ্যম')); ?>

                    <select name="payment_method">
                        <option value="cash"><?php echo e(t('Cash','নগদ')); ?></option>
                        <option value="bank"><?php echo e(t('Bank','ব্যাংক')); ?></option>
                    </select>
                </label>
                <label>
                    <?php echo e(t('Amount received','গৃহীত টাকা')); ?>

                    <input name="tendered" type="number" min="0" step=".01" value="0">
                </label>
                <label>
                    <?php echo e(t('Payment reference','পেমেন্ট রেফারেন্স')); ?>

                    <input name="payment_reference" maxlength="255">
                </label>
            </div>

            
            <div class="pos-actions" id="pos-quick">
                <button type="button" class="pos-secondary" data-cash="exact">
                    <?php echo e(t('Exact','সঠিক পরিমাণ')); ?>

                </button>
                <?php $__currentLoopData = [100,500,1000,2000]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $amount): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <button type="button" class="pos-secondary" data-cash="<?php echo e($amount); ?>">
                        ৳<?php echo e($amount); ?>

                    </button>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>

            
            <div class="pos-totals">
                <div>
                    <span><?php echo e(t('Change','ফেরত টাকা')); ?></span>
                    <strong id="pos-change">৳0.00</strong>
                </div>
                <div>
                    <span><?php echo e(t('Remaining due','অবশিষ্ট বাকি')); ?></span>
                    <strong id="pos-due">৳0.00</strong>
                </div>
            </div>

            <p id="pos-pay-message" role="status" class="pos-muted"></p>

            <button type="submit" id="pos-submit" class="pos-primary">
                <?php echo e(t('Confirm sale','বিক্রয় নিশ্চিত করুন')); ?>

            </button>
        </dialog>
    </form>
<dialog id="pos-success" class="pos-dialog pos-success-dialog" aria-labelledby="pos-success-title">
    <div class="pos-section-head"><h2 id="pos-success-title"><?php echo e(t('Sale completed','বিক্রয় সম্পন্ন')); ?></h2><button type="button" class="pos-secondary" id="pos-success-close">×</button></div>
    <div id="pos-receipt-preview" class="pos-receipt-preview"></div>
    <div class="pos-actions"><button type="button" class="pos-secondary" id="pos-print"><?php echo e(t('Print receipt','রসিদ প্রিন্ট')); ?></button><button type="button" class="pos-primary" id="pos-next"><?php echo e(t('New sale','নতুন বিক্রয়')); ?></button></div>
</dialog>
</main>
</div>

<?php echo $__env->make('public.business.admin.retail.pos.script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\retail\pos\index.blade.php ENDPATH**/ ?>