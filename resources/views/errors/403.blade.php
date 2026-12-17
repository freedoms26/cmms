@extends('errors.layout')

@section('title', 'Tidak punya akses')

@section('heading', 'Anda tidak punya akses ke halaman ini')

@section('content')
    @php
        // Controllers often abort(403, '...') with a specific reason (e.g.
        // "hanya tersedia untuk role PIC"); show it instead of the generic
        // line. Bare framework defaults add nothing, so they are skipped.
        $reason = isset($exception) ? trim($exception->getMessage()) : '';
        $reason = in_array($reason, ['', 'Unauthorized', 'Forbidden', 'This action is unauthorized.'], true) ? '' : $reason;
    @endphp

    <p>{{ $reason !== '' ? $reason : 'Role akun Anda tidak diizinkan membuka halaman atau menjalankan aksi ini.' }}</p>

    <h2>Yang bisa dilakukan</h2>
    <ol>
        <li>Kalau seharusnya bisa, minta admin FreeDOMS mengecek role dan area akun Anda.</li>
        <li>Kalau HP ini dipakai bergantian, pastikan yang sedang login adalah akun Anda sendiri.</li>
    </ol>
@endsection

@section('actions')
    <a href="{{ url('/dashboard') }}" class="btn btn-primary">Ke dashboard</a>
    <button type="button" class="btn btn-outline" data-action="back">Kembali</button>
@endsection
