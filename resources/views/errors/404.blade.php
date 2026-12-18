@extends('errors.layout')

@section('title', 'Halaman tidak ditemukan')

@section('heading', 'Halaman tidak ditemukan')

@section('content')
    <p>Alamat ini tidak ada, atau datanya sudah dihapus.</p>

    <h2>Yang bisa dilakukan</h2>
    <ol>
        <li>Kalau halaman ini terbuka dari scan QR, cocokkan nomor mesin di label dengan data mesin di FreeDOMS.</li>
        <li>Kalau dari link yang diketik, cek lagi ejaannya, atau buka lewat menu di dashboard.</li>
    </ol>
@endsection

@section('actions')
    <a href="{{ url('/dashboard') }}" class="btn btn-primary">Ke dashboard</a>
    <button type="button" class="btn btn-outline" data-action="back">Kembali</button>
@endsection
