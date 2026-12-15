@extends('layouts')

@section('page_title', 'User Guide')

{{-- System Settings › Help › User Guide (RSC 2026-11-17: "add user guide/
     manual in the system"). The User's Guide of the manuscript (Appendix D),
     every screen with its lettered labels, kept in resources/data/
     user-guide.json with its pictures in public/user-guide/. Sections added or
     changed after the Final Oral Defense are marked NEW or UPDATED. --}}

@push('styles')
<style>
.ug { display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 12px; align-items: start; }
.ug-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-xs); }
.ug-toc { position: sticky; top: 76px; max-height: calc(100dvh - 96px); overflow: auto; padding: 12px; font-size: 13px; }
.ug-search { width: 100%; height: 36px; border: 1px solid var(--border-md); border-radius: 9px; padding: 0 11px; background: var(--surface); color: var(--text-primary); font: inherit; margin-bottom: 6px; }
.ug-toc h6 { font-size: 10px; letter-spacing: .13em; color: var(--text-muted); font-weight: 800; margin: 14px 6px 5px; }
.ug-toc a { display: flex; align-items: center; gap: 6px; padding: 6px 8px; border-radius: 7px; color: var(--text-secondary); text-decoration: none; line-height: 1.3; }
.ug-toc a:hover { background: var(--bg-subtle); color: var(--text-primary); }
.ug-toc a.on { background: var(--brand-subtle); color: var(--brand); font-weight: 700; }
.ug-toc a[hidden] { display: none; }
.ug-tag { font-size: 9px; font-weight: 800; letter-spacing: .06em; border-radius: 5px; padding: 1px 5px; margin-left: auto; flex: none; }
.ug-tag.new { background: var(--success-soft); color: var(--success); }
.ug-tag.upd { background: var(--warning-soft); color: var(--warning); }
.ug-doc { padding: 22px 28px; color: var(--text-secondary); font-size: 14px; line-height: 1.65; }
.ug-doc > p.ug-intro { margin: 0 0 8px; font-size: 14px; }
.ug-grp { margin: 26px 0 0; padding-top: 14px; border-top: 2px solid var(--border-md); font-size: 12px; letter-spacing: .14em; font-weight: 800; color: var(--text-muted); }
.ug-sec { padding: 14px 0 8px; scroll-margin-top: 80px; }
.ug-sec[hidden] { display: none; }
.ug-sec h2 { font-size: 19px; font-weight: 800; color: var(--text-primary); margin: 0 0 6px; display: flex; align-items: center; gap: 8px; }
.ug-sec h2 .ug-tag { margin-left: 0; font-size: 10px; padding: 2px 7px; }
.ug-shot { display: block; width: 100%; max-width: 980px; border: 1px solid var(--border); border-radius: 10px; margin: 12px 0; background: var(--bg-subtle); }
.ug-cap { font-style: italic; text-align: center; color: var(--text-muted); margin: -4px 0 8px; font-size: 13px; }
.ug-items { list-style: none; margin: 6px 0; padding: 0; display: flex; flex-direction: column; gap: 5px; }
.ug-items li { display: grid; grid-template-columns: 26px minmax(0, 1fr); gap: 8px; }
.ug-items li b.l { width: 22px; height: 22px; border-radius: 50%; background: #1e3a8a; color: #fff; display: grid; place-items: center; font-size: 11.5px; text-transform: uppercase; margin-top: 2px; }
.ug-items li span b { color: var(--text-primary); }
.ug-note { margin: 8px 0; padding: 9px 12px; border-radius: 9px; background: var(--brand-subtle); color: var(--text-primary); font-size: 13.5px; }
.ug-note b { color: var(--brand); }
.ug-empty { padding: 30px; text-align: center; color: var(--text-muted); }
mark.ug-hit { background: #fde68a; color: inherit; padding: 0 1px; border-radius: 3px; }
@media (max-width: 900px) { .ug { grid-template-columns: 1fr; } .ug-toc { position: static; max-height: none; } }
@media print {
    .sidebar, .topbar, .page-head-actions, .ug-toc, #jeyancoBotFab, .bot-fab { display: none !important; }
    .ug { display: block; } .ug-card { border: 0; box-shadow: none; } .ug-doc { padding: 0; }
    .ug-sec { page-break-inside: avoid; } .ug-shot { max-width: 100%; }
}
</style>
@endpush

@section('content')
@php
    $slug = fn ($t) => \Illuminate\Support\Str::slug($t);
    // "Name — what it does": the name in bold, as in the printed guide.
    $itemHtml = function (string $text) {
        $parts = explode(' — ', $text, 2);
        return count($parts) === 2 ? '<b>' . e($parts[0]) . '</b> — ' . e($parts[1]) : e($text);
    };
    $img = fn ($key) => $key && is_file(public_path('user-guide/' . $key . '.jpg')) ? asset('user-guide/' . $key . '.jpg') : null;
@endphp
<x-page-header :title="__('User Guide')">
    <x-slot:badge>{{ __('System Settings › Help') }}</x-slot:badge>
    <x-slot:actions>
        @if(auth()->user()?->isAdmin())
            <a class="ss-btn" href="{{ route('system-settings.about') }}" style="display:inline-flex;align-items:center;height:34px;padding:0 12px;border:1px solid var(--border-md);border-radius:8px;text-decoration:none;color:var(--text-primary);font-weight:600;font-size:12.5px">{{ __('Back to System Settings') }}</a>
        @endif
        <button type="button" onclick="window.print()" style="height:34px;padding:0 14px;border-radius:8px;border:1px solid var(--brand);background:var(--brand);color:#fff;font-weight:700;font-size:12.5px">{{ __('Print / Save as PDF') }}</button>
    </x-slot:actions>
</x-page-header>

<div class="ug">
    <nav class="ug-card ug-toc" aria-label="{{ __('Contents') }}">
        <input type="search" class="ug-search" id="ugSearch" placeholder="{{ __('Search the guide…') }}" aria-label="{{ __('Search the guide') }}">
        @foreach($guide['groups'] as $g)
            <h6>{{ $g['title'] }}</h6>
            @foreach($g['sections'] as $s)
                <a href="#{{ $slug($s['title']) }}" data-ug-link="{{ $slug($s['title']) }}">{{ $s['title'] }}
                    @if(! empty($s['isNew']))<span class="ug-tag new">NEW</span>@elseif(! empty($s['updated']))<span class="ug-tag upd">UPDATED</span>@endif
                </a>
            @endforeach
        @endforeach
    </nav>

    <article class="ug-card ug-doc" id="ugDoc">
        <p class="ug-intro">{{ $guide['intro'] }}</p>
        @foreach($guide['groups'] as $g)
            <div class="ug-grp">{{ $g['title'] }}</div>
            @foreach($g['sections'] as $s)
                <section class="ug-sec" id="{{ $slug($s['title']) }}">
                    <h2>{{ $s['title'] }}
                        @if(! empty($s['isNew']))<span class="ug-tag new">NEW</span>@elseif(! empty($s['updated']))<span class="ug-tag upd">UPDATED</span>@endif
                    </h2>
                    @if($s['intro'] !== '')<p>{{ $s['intro'] }}</p>@endif
                    @foreach($s['parts'] as $p)
                        @php $src = $img($p['image'] ?? null); @endphp
                        @if($src)
                            <img class="ug-shot" src="{{ $src }}" alt="{{ $s['title'] }}{{ $p['caption'] ? ' ' . $p['caption'] : '' }}" loading="lazy">
                        @endif
                        @if(! empty($p['caption']))<p class="ug-cap">{{ $p['caption'] }}</p>@endif
                        @if(! empty($p['items']))
                            <ul class="ug-items">
                                @foreach($p['items'] as [$l, $t])
                                    <li><b class="l">{{ $l }}</b><span>{!! $itemHtml($t) !!}</span></li>
                                @endforeach
                            </ul>
                        @endif
                        @foreach($p['notes'] ?? [] as $n)
                            <div class="ug-note"><b>{{ __('Note:') }}</b> {{ $n }}</div>
                        @endforeach
                    @endforeach
                </section>
            @endforeach
        @endforeach
        <div class="ug-empty" id="ugNone" hidden>{{ __('Nothing in the guide matches that.') }}</div>
    </article>
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    var input = document.getElementById('ugSearch'), doc = document.getElementById('ugDoc');
    if (!input || !doc) return;
    var secs = Array.prototype.slice.call(doc.querySelectorAll('.ug-sec'));
    var links = Array.prototype.slice.call(document.querySelectorAll('[data-ug-link]'));
    var none = document.getElementById('ugNone');
    function clearMarks() { doc.querySelectorAll('mark.ug-hit').forEach(function (m) { m.replaceWith(document.createTextNode(m.textContent)); }); doc.normalize(); }
    function mark(el, q) {
        var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT), nodes = [], n;
        while ((n = walker.nextNode())) nodes.push(n);
        nodes.forEach(function (t) {
            var i = t.nodeValue.toLowerCase().indexOf(q); if (i < 0) return;
            var m = document.createElement('mark'); m.className = 'ug-hit';
            var after = t.splitText(i); after.splitText(q.length); m.textContent = after.nodeValue; after.replaceWith(m);
        });
    }
    var timer;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var q = input.value.trim().toLowerCase(), shown = 0;
            clearMarks();
            secs.forEach(function (s) {
                var hit = !q || s.textContent.toLowerCase().indexOf(q) >= 0;
                s.hidden = !hit; if (hit) { shown++; if (q) mark(s, q); }
                var l = links.find(function (a) { return a.getAttribute('data-ug-link') === s.id; });
                if (l) l.hidden = !hit;
            });
            none.hidden = shown > 0;
        }, 200);
    });
    // The contents follow the reading.
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) {
                if (!e.isIntersecting) return;
                links.forEach(function (a) { a.classList.toggle('on', a.getAttribute('data-ug-link') === e.target.id); });
            });
        }, { rootMargin: '-80px 0px -70% 0px' });
        secs.forEach(function (s) { io.observe(s); });
    }
})();
</script>
@endpush
