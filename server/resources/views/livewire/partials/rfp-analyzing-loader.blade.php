{{-- Shared "Analyzing your RFP" scene. Included inside the wire:loading container of the
     screen + rescan modals. Animations are pure CSS, so they restart each time the
     container goes from display:none to display:flex. --}}
<div class="rfpx-stage" aria-hidden="true">
    {{-- R2 does the reading --}}
    <div class="rfpx-droid">
        <span class="rfpx-droid-glow"></span>
        <img src="{{ asset('images/r2d2.gif') }}" alt="" class="rfpx-droid-img">
        <span class="rfpx-droid-shadow"></span>
    </div>

    {{-- Data stream flowing from the document into the droid --}}
    <div class="rfpx-stream">
        @for ($i = 0; $i < 6; $i++)
            <span style="animation-delay: {{ $i * 0.3 }}s;"></span>
        @endfor
    </div>

    {{-- The document being scanned --}}
    <div class="rfpx-doc">
        <span class="rfpx-doc-fold"></span>
        <div class="rfpx-doc-lines">
            @foreach ([55, 100, 92, 100, 70, 100, 85, 96, 40] as $i => $width)
                <span style="width: {{ $width }}%; animation-delay: {{ $i * 0.26 }}s;"></span>
            @endforeach
        </div>
        <span class="rfpx-doc-scan"></span>
    </div>
</div>

<div class="rfpx-bar"><span></span></div>

{{-- Narrated progress feed: lines appear one at a time, the newest is "live", older ones tick off.
     Timed (5s per line), not tied to real progress; the last line stays live until the request returns. --}}
@php
    $rfpxUpdates = [
        'Scanning RFP',
        'Parsing scope of work',
        'Identifying opportunities',
        'Extracting requirements',
        'Checking deadlines and budget',
        'Flagging risks',
        'Scoring fit',
        'Finalizing analysis',
    ];
    $rfpxInterval = 5;
@endphp
<div class="rfpx-feed" role="status" aria-label="Analyzing your RFP">
<div class="rfpx-feed-track">
    @foreach ($rfpxUpdates as $i => $update)
        <div class="rfpx-feed-line {{ $loop->last ? 'rfpx-feed-last' : '' }}" style="--rfpx-delay: {{ $i * $rfpxInterval }}s;">
            <span class="rfpx-feed-icon">
                <span class="rfpx-feed-dot"></span>
                <span class="rfpx-feed-check">&#10003;</span>
            </span>
            <span class="rfpx-feed-text">{{ $update }}&hellip;</span>
        </div>
    @endforeach
</div>
</div>

<div style="margin-top: 1rem; display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; color: #6b7280; text-align: center;">
    <span style="position: relative; display: inline-flex; width: 0.625rem; height: 0.625rem;">
        <span style="position: absolute; inset: 0; border-radius: 9999px; background-color: #f87171; opacity: 0.75; animation: rfp-ping 1.4s cubic-bezier(0, 0, 0.2, 1) infinite;"></span>
        <span style="position: relative; display: inline-block; width: 0.625rem; height: 0.625rem; border-radius: 9999px; background-color: #ef4444;"></span>
    </span>
    <span>Processing typically takes 30&ndash;60 seconds. Please don't close this window.</span>
</div>

<style>
    .rfpx-stage {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.75rem;
        width: 100%;
        max-width: 26rem;
        padding: 1.25rem 1rem;
        border-radius: 1rem;
        /* Kept near-white so the GIF's white background blends away (see multiply below). */
        background:
            radial-gradient(ellipse at 30% 55%, rgba(59, 130, 246, 0.10), transparent 60%),
            linear-gradient(#f8fafc, #ffffff);
        border: 1px solid #eef2f7;
        overflow: hidden;
    }

    /* Droid */
    .rfpx-droid {
        position: relative;
        flex: 0 0 auto;
        width: 9rem;
        height: 9rem;
    }
    .rfpx-droid-img {
        position: relative;
        z-index: 1;
        display: block;
        width: 100%;
        height: 100%;
        object-fit: contain;
        mix-blend-mode: multiply;
        filter: brightness(1.05) contrast(1.05);
        animation: rfpx-bob 2.4s ease-in-out infinite;
    }
    .rfpx-droid-glow {
        position: absolute;
        inset: 8%;
        border-radius: 9999px;
        background: radial-gradient(circle, rgba(59, 130, 246, 0.28), transparent 68%);
        animation: rfpx-glow 2.4s ease-in-out infinite;
    }
    .rfpx-droid-shadow {
        position: absolute;
        left: 18%;
        right: 18%;
        bottom: 0.1rem;
        height: 0.5rem;
        border-radius: 9999px;
        background: radial-gradient(ellipse, rgba(15, 23, 42, 0.22), transparent 70%);
        animation: rfpx-shadow 2.4s ease-in-out infinite;
    }

    /* Data stream (document -> droid) */
    .rfpx-stream {
        position: relative;
        flex: 1 1 3rem;
        min-width: 2rem;
        max-width: 4.5rem;
        height: 0.375rem;
    }
    .rfpx-stream span {
        position: absolute;
        top: 0;
        right: 0;
        width: 0.375rem;
        height: 0.375rem;
        border-radius: 9999px;
        background-color: #3b82f6;
        box-shadow: 0 0 6px rgba(59, 130, 246, 0.8);
        opacity: 0;
        animation: rfpx-stream 1.8s linear infinite;
    }
    .rfpx-stream span:nth-child(3n) {
        background-color: #ef4444;
        box-shadow: 0 0 6px rgba(239, 68, 68, 0.8);
    }

    /* Document */
    .rfpx-doc {
        position: relative;
        flex: 0 0 auto;
        width: 6.25rem;
        height: 8rem;
        padding: 0.875rem 0.75rem;
        border-radius: 0.375rem;
        background-color: #ffffff;
        border: 1px solid #e5e7eb;
        box-shadow: 0 6px 16px -6px rgba(15, 23, 42, 0.25);
        overflow: hidden;
    }
    .rfpx-doc-fold {
        position: absolute;
        top: 0;
        right: 0;
        width: 1rem;
        height: 1rem;
        background: linear-gradient(225deg, #f8fafc 50%, #e5e7eb 50%);
        border-bottom-left-radius: 0.25rem;
    }
    .rfpx-doc-lines {
        display: flex;
        flex-direction: column;
        gap: 0.375rem;
    }
    .rfpx-doc-lines span {
        display: block;
        height: 0.3125rem;
        border-radius: 9999px;
        background-color: #e5e7eb;
        animation: rfpx-line 2.6s ease-in-out infinite;
    }
    .rfpx-doc-lines span:first-child {
        height: 0.4375rem;
        margin-bottom: 0.125rem;
        background-color: #cbd5e1;
    }
    .rfpx-doc-scan {
        position: absolute;
        left: 0;
        right: 0;
        top: 0;
        height: 2rem;
        margin-top: -2rem;
        background: linear-gradient(to bottom, transparent, rgba(59, 130, 246, 0.22));
        border-bottom: 2px solid #3b82f6;
        box-shadow: 0 2px 10px rgba(59, 130, 246, 0.7);
        animation: rfpx-scan 2.6s cubic-bezier(0.45, 0, 0.55, 1) infinite;
    }

    /* Narrated progress feed */
    .rfpx-feed {
        width: 100%;
        max-width: 17rem;
        height: 6.5rem; /* 4 lines */
        margin-top: 1rem;
        overflow: hidden;
    }
    /* Lines 5-8 arrive at 20s/25s/30s/35s; shift the track up one line for each. */
    .rfpx-feed-track {
        animation: rfpx-feed-scroll 20s ease-in-out 20s both;
    }
    .rfpx-feed-line {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex: 0 0 auto;
        max-height: 0;
        opacity: 0;
        overflow: hidden;
        font-size: 0.9375rem;
        line-height: 1.625rem;
        white-space: nowrap;
        animation:
            rfpx-feed-in 0.45s ease-out var(--rfpx-delay) both,
            rfpx-feed-text 5s linear var(--rfpx-delay) both;
    }
    .rfpx-feed-icon {
        position: relative;
        flex: 0 0 1rem;
        width: 1rem;
        height: 1rem;
    }
    .rfpx-feed-dot,
    .rfpx-feed-check {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .rfpx-feed-dot::before {
        content: "";
        width: 0.5rem;
        height: 0.5rem;
        border-radius: 9999px;
        background-color: #3b82f6;
        animation: rfpx-feed-pulse 1s ease-in-out infinite;
    }
    .rfpx-feed-dot { animation: rfpx-feed-dot 5s linear var(--rfpx-delay) both; }
    .rfpx-feed-check {
        font-size: 0.8125rem;
        font-weight: 700;
        color: #16a34a;
        animation: rfpx-feed-check 5s linear var(--rfpx-delay) both;
    }
    /* The final line never completes: it stays live until the response arrives. */
    .rfpx-feed-last { animation: rfpx-feed-in 0.45s ease-out var(--rfpx-delay) both; color: #111827; font-weight: 600; }
    .rfpx-feed-last .rfpx-feed-dot { animation: none; }
    .rfpx-feed-last .rfpx-feed-check { animation: none; opacity: 0; }

    /* Indeterminate progress bar */
    .rfpx-bar {
        position: relative;
        width: 100%;
        max-width: 16rem;
        height: 0.25rem;
        margin-top: 1.25rem;
        border-radius: 9999px;
        background-color: #e5e7eb;
        overflow: hidden;
    }
    .rfpx-bar span {
        position: absolute;
        top: 0;
        bottom: 0;
        left: 0;
        width: 40%;
        border-radius: 9999px;
        background: linear-gradient(90deg, #3b82f6, #ef4444);
        animation: rfpx-bar 1.6s ease-in-out infinite;
    }

    @keyframes rfpx-bob {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-0.25rem); }
    }
    @keyframes rfpx-glow {
        0%, 100% { transform: scale(0.9); opacity: 0.6; }
        50% { transform: scale(1.1); opacity: 1; }
    }
    @keyframes rfpx-shadow {
        0%, 100% { transform: scaleX(1); opacity: 1; }
        50% { transform: scaleX(0.85); opacity: 0.7; }
    }
    @keyframes rfpx-stream {
        0% { right: 0; opacity: 0; transform: scale(0.6); }
        15% { opacity: 1; transform: scale(1); }
        85% { opacity: 1; transform: scale(1); }
        100% { right: 100%; opacity: 0; transform: scale(0.6); }
    }
    @keyframes rfpx-scan {
        0% { top: 0; }
        100% { top: calc(100% + 2rem); }
    }
    @keyframes rfpx-line {
        0%, 100% { background-color: #e5e7eb; }
        12% { background-color: #93c5fd; }
        30% { background-color: #e5e7eb; }
    }
    @keyframes rfpx-feed-scroll {
        0% { transform: translateY(0); }
        2.25%, 25% { transform: translateY(-1.625rem); }
        27.25%, 50% { transform: translateY(-3.25rem); }
        52.25%, 75% { transform: translateY(-4.875rem); }
        77.25%, 100% { transform: translateY(-6.5rem); }
    }
    @keyframes rfpx-feed-in {
        from { max-height: 0; opacity: 0; transform: translateY(0.5rem); }
        to { max-height: 1.625rem; opacity: 1; transform: translateY(0); }
    }
    @keyframes rfpx-feed-text {
        0%, 94% { color: #111827; font-weight: 600; }
        100% { color: #9ca3af; font-weight: 400; }
    }
    @keyframes rfpx-feed-dot {
        0%, 94% { opacity: 1; }
        100% { opacity: 0; }
    }
    @keyframes rfpx-feed-check {
        0%, 94% { opacity: 0; transform: scale(0.4); }
        100% { opacity: 1; transform: scale(1); }
    }
    @keyframes rfpx-feed-pulse {
        0%, 100% { transform: scale(0.7); opacity: 0.5; }
        50% { transform: scale(1.15); opacity: 1; }
    }
    @keyframes rfpx-bar {
        0% { left: -40%; }
        100% { left: 100%; }
    }

    @media (prefers-reduced-motion: reduce) {
        .rfpx-droid-img,
        .rfpx-droid-glow,
        .rfpx-droid-shadow,
        .rfpx-doc-scan,
        .rfpx-doc-lines span,
        .rfpx-stream span,
        .rfpx-bar span {
            animation: none;
        }
        .rfpx-doc-scan,
        .rfpx-stream { display: none; }
        .rfpx-bar span { width: 100%; opacity: 0.5; }
        /* Feed still appears line by line, just without the slide/pulse. */
        .rfpx-feed-dot::before { animation: none; }
    }
</style>
