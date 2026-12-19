<form method="GET" class="dlv-filters" id="listui-extra-filter" data-listui-filter-row>
 <input type="hidden" name="per_page" value="{{ request('per_page',15) }}">
 <label>{{ t('Search orders','অর্ডার খুঁজুন') }}<input class="ret-input" name="q" value="{{ request('q') }}" maxlength="100" placeholder="{{ t('Order, customer, phone or tracking','অর্ডার, গ্রাহক, ফোন বা ট্র্যাকিং') }}"></label>
 <label>{{ t('Delivery state','ডেলিভারির অবস্থা') }}<select class="ret-input" name="state"><option value="all" @selected(($state??request('state','all'))==='all')>{{ t('All deliveries','সব ডেলিভারি') }}</option><option value="active" @selected(($state??'')==='active')>{{ t('Active deliveries','চলমান ডেলিভারি') }}</option>@foreach(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::QUEUE_STATES as $value)<option value="{{ $value }}" @selected(($state??request('state'))===$value)>{{ $labels[$value] }}</option>@endforeach</select></label>
 <label>{{ t('Order channel','অর্ডার চ্যানেল') }}<select class="ret-input" name="channel"><option value="">{{ t('All channels','সব চ্যানেল') }}</option><option value="online" @selected(request('channel')==='online')>{{ t('Online','অনলাইন') }}</option><option value="admin" @selected(request('channel')==='admin')>{{ t('Admin','অ্যাডমিন') }}</option></select></label>
 <label>{{ t('Order date from','অর্ডারের শুরু তারিখ') }}<input class="ret-input" type="date" name="from" value="{{ request('from') }}"></label>
 <label>{{ t('Order date to','অর্ডারের শেষ তারিখ') }}<input class="ret-input" type="date" name="to" value="{{ request('to') }}"></label>
 <button class="ret-btn" type="submit">{{ t('Apply','দেখুন') }}</button>
</form>
