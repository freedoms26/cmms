@extends('errors.layout')

@section('title', 'Sesi habis')

@section('heading', 'Sesi Anda sudah habis')

@section('content')
    <p>Halaman ini terbuka terlalu lama tanpa aktivitas, jadi FreeDOMS menolak penyimpanan demi keamanan.</p>

    <div class="notice" role="status">
        <strong>Isian terakhir belum tersimpan.</strong>
        Formulir perlu dimuat ulang sebelum bisa disimpan, dan isiannya akan kosong lagi.
    </div>

    <h2>Yang bisa dilakukan</h2>
    <ol>
        <li>Tekan Kembali ke formulir. Salin dulu catatan yang panjang, lalu muat ulang halaman formulir itu.</li>
        <li>Isi lagi dan simpan. Kalau diminta login, login dulu lalu buka formulirnya lagi.</li>
    </ol>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary" data-action="back">Kembali ke formulir</button>
@endsection
