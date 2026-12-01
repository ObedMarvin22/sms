@props(['values' => [], 'tone' => 'series-1', 'label' => ''])
{{-- A small trend line for a KPI card. Missing values (null) leave a gap; the card's number carries the meaning. --}}
@php
    $known = array_filter($values, fn ($v) => $v !== null);
    $lo = $known === [] ? 0 : min($known);
    $hi = $known === [] ? 1 : max($known);
    $span = $hi - $lo ?: 1;
    $n = count($values);
    $d = '';
    $pen = false;
    foreach ($values as $i => $v) {
        if ($v === null) { $pen = false; continue; }
        $d .= ($pen ? ' L ' : ' M ').round($n <= 1 ? 50 : $i * 100 / ($n - 1), 2).' '.round(90 - ($v - $lo) * 80 / $span, 2);
        $pen = true;
    }
@endphp
@if (count($known) > 1)
    <svg {{ $attributes->class(['viz h-8 w-24 overflow-visible']) }} viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="{{ $label }}">
        <path d="{{ trim($d) }}" fill="none" stroke="var(--{{ $tone }})" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
    </svg>
@endif
