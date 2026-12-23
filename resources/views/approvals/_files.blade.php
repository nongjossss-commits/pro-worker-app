{{-- ไฟล์แนบของลูกจ้างหนึ่งคนในกล่องตรวจ (2026-12-23 เจ้าของ): QR สำหรับจ่าย แล้วตามด้วยหลักฐานการดำเนินงาน
     เอาเมาส์ชี้ = ภาพขยาย · คลิก = หน้าดูภาพใหญ่ เลื่อนซ้าย/ขวาไปทุกไฟล์ของใบเบิก (คนที่ 1 → QR, หลักฐาน → คนที่ 2 …)
     ต้องอยู่ภายใน [data-att-gallery] หนึ่งอันต่อใบเบิก (public/js/attach-ui.js)
     QR ที่หลายคนใช้ร่วมกันมี ?for= ต่อคน เพื่อให้ขึ้นซ้ำตามลำดับของแต่ละคน --}}
@php
    $who = \App\Services\Approvals\ClaimReview::name($e);
    $ch = $e->paymentChannel;
    $chFiles = $ch ? ($ch->files ?? []) : [];
    $ev = $e->files ?? collect();
    $isImg = fn ($mime, $name) => str_starts_with((string) $mime, 'image/') || preg_match('/\.(png|jpe?g|gif|webp|bmp)$/i', (string) $name);
@endphp
<div class="xp-thumbs" style="gap:.3rem">
    @foreach($chFiles as $i => $f)
        @php $url = route('payment-channels.file', [$ch->id, $i]).'?for='.$e->id; $img = $isImg($f['mime'] ?? '', $f['name'] ?? ''); @endphp
        <a class="xp-thumb border-warning" style="width:60px;height:60px" href="{{ $url }}" target="_blank" rel="noopener"
           title="QR — {{ $who }}" data-att-view="{{ $url }}" data-att-name="QR — {{ $who }}" data-att-image="{{ $img ? 1 : 0 }}" @unless($img) data-pdf-thumb="{{ $url }}" @endunless>
            @if($img)<img src="{{ $url }}" alt="" loading="lazy">@else<i class="bi bi-file-earmark-pdf fs-4 text-danger"></i>@endif
            <span class="badge bg-warning text-dark position-absolute bottom-0 start-0 m-1" style="font-size:.6rem">QR</span>
        </a>
    @endforeach
    @foreach($ev as $n => $f)
        @php $url = route('employee-expenses.file', $f); $img = $f->isImage(); $cap = __('Proof of work').' '.($n + 1).'/'.$ev->count().' — '.$who; @endphp
        <a class="xp-thumb" style="width:60px;height:60px" href="{{ $url }}" target="_blank" rel="noopener"
           title="{{ $cap }}" data-att-view="{{ $url }}" data-att-name="{{ $cap }}" data-att-image="{{ $img ? 1 : 0 }}" @unless($img) data-pdf-thumb="{{ $url }}" @endunless>
            @if($img)<img src="{{ $url }}" alt="" loading="lazy">@else<i class="bi bi-file-earmark-pdf fs-4 text-danger"></i>@endif
        </a>
    @endforeach
    @if(! $chFiles && $ev->isEmpty())
        <span class="text-muted small">{{ __('No files') }}</span>
    @endif
</div>
