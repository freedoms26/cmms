@extends('errors.layout')

@section('title', 'Kesalahan server')

@section('heading', 'Terjadi kesalahan di server')

@section('content')
    <p>Server gagal menyelesaikan permintaan ini. Kesalahannya sudah tercatat di log untuk admin.</p>

    <h2>Yang bisa dilakukan</h2>
    <ol>
        <li>Muat ulang halaman. Kalau tadi sedang menyimpan, cek dulu apakah datanya sudah masuk sebelum menyimpan lagi.</li>
        <li>Kalau masih muncul, kirim waktu kejadian di bawah ke admin FreeDOMS supaya log-nya mudah dicari.</li>
    </ol>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary" data-action="reload">Muat ulang halaman</button>
    <a href="{{ url('/dashboard') }}" class="btn btn-outline">Ke dashboard</a>
@endsection

@section('reference')
    Waktu kejadian: {{ ($time ?? now())->locale('id')->translatedFormat('j M Y, H.i T') }}
@endsection
