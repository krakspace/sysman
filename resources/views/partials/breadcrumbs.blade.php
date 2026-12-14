<nav class="mb-2" aria-label="Breadcrumb">
    <ol class="breadcrumb breadcrumb-arrows flex-wrap mb-0">
        @foreach ($breadcrumbs as $crumb)
            <li @class(['breadcrumb-item', 'active' => $loop->last])>
                @if ($loop->last)
                    <span aria-current="page">{{ __($crumb['label']) }}</span>
                @elseif (isset($crumb['route']))
                    <a href="{{ route($crumb['route']) }}">{{ __($crumb['label']) }}</a>
                @else
                    <span>{{ __($crumb['label']) }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
