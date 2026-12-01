<form method="GET" action="{{url()->current()}}" class="aa-list-toolbar" id="aa-filter-form">
    <div class="aa-list-toolbar-actions">
        <select name="per_page" class="aa-field aa-list-per-page" aria-label="{{t('Rows per page','প্রতি পৃষ্ঠায় সারি')}}" onchange="this.form.requestSubmit()" data-search-select="off">
            @foreach([10,15,25,50,100] as $limit)<option value="{{$limit}}" @selected((int)request('per_page', $aaDefaultPerPage ?? 15)===$limit)>{{$limit}} {{t('per page','প্রতি পৃষ্ঠায়')}}</option>@endforeach
        </select>
        <button type="button" class="aa-list-toggle aa-button secondary" data-aa-list-toggle aria-controls="aa-list-filter-row" aria-expanded="true">☷ <span>{{t('Hide Column Filters','কলাম ফিল্টার লুকান')}}</span></button>
        <a class="aa-button secondary aa-list-reset" href="{{url()->current()}}" title="{{t('Reset all filters','সব ফিল্টার রিসেট')}}">↺ <span>{{t('Reset','রিসেট')}}</span></a>
        <span class="aa-list-separator" aria-hidden="true"></span>
        <button class="aa-button secondary aa-list-excel" type="submit" name="export" value="excel" title="{{t('Download filtered Excel','ফিল্টার করা এক্সেল')}}">▧ <span>Excel</span></button>
        <button class="aa-button secondary aa-list-pdf" type="submit" name="export" value="pdf" title="{{t('Download filtered PDF','ফিল্টার করা পিডিএফ')}}">▤ <span>PDF</span></button>
    </div>
</form>
