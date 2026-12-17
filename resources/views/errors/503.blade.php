@extends('errors.layout')

@section('title', 'Sedang perawatan')

@section('heading', 'FreeDOMS sedang dalam perawatan')

@section('content')
    <p>Admin sedang memperbarui aplikasi, jadi halaman ini belum bisa dibuka. Data yang sudah tersimpan sebelumnya tetap aman.</p>

    <h2>Yang bisa dilakukan</h2>
    <ol>
        <li>Tunggu beberapa menit, lalu muat ulang halaman.</li>
        <li>Kalau ada pekerjaan yang mendesak, catat dulu di kertas dan masukkan setelah aplikasi kembali normal.</li>
    </ol>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary" data-action="reload">Muat ulang halaman</button>
@endsection
