<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
    <a itemprop="item" href="{{ route('admin.dashboard') }}"><span itemprop="name">{{ __('admin.breadcrumb_dashboard') }}</span></a>
    <meta itemprop="position" content="2">
</li>
@isset($crumb)
<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
    <a itemprop="item" href="{{ route('admin.level_scales.index') }}"><span itemprop="name">{{ __('levelscales.title') }}</span></a>
    <meta itemprop="position" content="3">
</li>
<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
    <span itemprop="name">{{ $crumb }}</span>
    <meta itemprop="position" content="4">
</li>
@else
<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
    <span itemprop="name">{{ __('levelscales.title') }}</span>
    <meta itemprop="position" content="3">
</li>
@endisset
