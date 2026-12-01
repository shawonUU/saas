<div class="aa-pagination aa-list-footer">
    <span class="aa-list-count">{{($paginator->firstItem()??0)}}–{{($paginator->lastItem()??0)}} {{t('of','মোট')}} {{$paginator->total()}} {{t('records','রেকর্ড')}}</span>
    <nav class="aa-list-pages" aria-label="{{t('List pages','তালিকার পৃষ্ঠা')}}">
        @if($paginator->onFirstPage())<span class="aa-list-page-disabled">{{t('Prev','আগের')}}</span>@else<a href="{{$paginator->previousPageUrl()}}">{{t('Prev','আগের')}}</a>@endif
        <span>{{$paginator->currentPage()}} / {{$paginator->lastPage()}}</span>
        @if($paginator->hasMorePages())<a href="{{$paginator->nextPageUrl()}}">{{t('Next','পরের')}}</a>@else<span class="aa-list-page-disabled">{{t('Next','পরের')}}</span>@endif
    </nav>
</div>
