@props(['value'])
@php([$label, $class] = \App\Support\Network\InfrastructureLabels::status($value))
<span class="wf-badge {{ $class }}">{{ $label }}</span>
