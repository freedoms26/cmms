@extends('errors.layout')

@section('title', 'Database tidak bisa dihubungi')

@section('heading', 'Server database sedang tidak bisa dihubungi')

@section('content')
    <p>Gangguan ini ada di server, bukan di HP atau isian Anda. Biasanya pulih sendiri dalam beberapa menit.</p>

    @unless ($isRead ?? true)
        <div class="notice" role="status">
            <strong>Isian terakhir belum tersimpan.</strong>
            Tekan Kembali ke formulir, pastikan isiannya masih ada, lalu simpan lagi setelah sekitar 1 menit.
        </div>
    @endunless

    <h2>Yang bisa dilakukan</h2>
    <ol>
        <li>Tunggu sekitar 1 menit, lalu {{ ($isRead ?? true) ? 'muat ulang halaman' : 'simpan ulang dari formulir' }}.</li>
        <li>Kalau masih muncul setelah beberapa kali mencoba, kirim kode di bawah ke admin FreeDOMS.</li>
    </ol>
@endsection

@section('actions')
    @if ($isRead ?? true)
        <button type="button" class="btn btn-primary" data-action="reload">Muat ulang halaman</button>
    @else
        <button type="button" class="btn btn-primary" data-action="back">Kembali ke formulir</button>
    @endif
@endsection

@section('reference')
    Kode <code>DB{{ empty($code) ? '' : '-'.$code }}</code>, {{ ($time ?? now())->locale('id')->translatedFormat('j M Y, H.i T') }}
@endsection
