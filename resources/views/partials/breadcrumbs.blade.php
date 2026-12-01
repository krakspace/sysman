<nav class="mb-2" aria-label="Breadcrumb">
    <ol class="breadcrumb breadcrumb-arrows flex-wrap mb-0">
        @foreach ($breadcrumbs as $crumb)
            <li @class(['breadcrumb-item', 'active' => $loop->last])>
                @if ($loop->last)
                    <span aria-current="page">{{ $crumb['label'] }}</span>
                @elseif (isset($crumb['route']))
                    <a href="{{ route($crumb['route']) }}">{{ $crumb['label'] }}</a>
                @else
                    <span>{{ $crumb['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
