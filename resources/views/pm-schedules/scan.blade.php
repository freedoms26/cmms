@extends('layouts.app')

@section('title', 'Scan QR Isi PM')

@php($fullWidth = true)

@section('content')
    <div class="mx-auto max-w-xl space-y-5" x-data="{ manualOpen: false }">
        <x-ui.page-header title="Scan QR (Isi PM)" description="Arahkan kamera ke QR code pada mesin untuk langsung membuka form Fill PM." />

        @if (session('error'))
            <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
        @endif

        <div class="overflow-hidden rounded-card border border-border bg-neutral-950">
            <div id="pm-scan-reader" class="min-h-[320px] bg-neutral-950 sm:min-h-[420px]"></div>
            <div class="border-t border-neutral-800 bg-neutral-900 p-4 text-center">
                <p id="pm-scan-status" class="mb-3 text-sm text-neutral-300" aria-live="polite">Arahkan kamera ke QR code nomor mesin.</p>
                <x-ui.button id="pm-scan-start" size="lg" class="focus-visible:outline-white">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553 2.276A2 2 0 0 1 20.658 14l-4.553 2.276A2 2 0 0 1 13 14.484v-4.968A2 2 0 0 1 15 10z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h.01M3 12h.01M3 18h.01M21 6h.01M21 12h.01M21 18h.01" />
                    </svg>
                    Turn on camera
                </x-ui.button>
            </div>
        </div>

        <div class="text-center">
            <button type="button" @click="manualOpen = !manualOpen" :aria-expanded="manualOpen.toString()" aria-controls="pm-scan-manual-form"
                class="inline-flex min-h-11 items-center rounded-control px-2 text-sm font-medium text-primary underline-offset-2 hover:underline">
                QR tidak terbaca? Masukkan nomor mesin manual
            </button>
            <form x-show="manualOpen" x-cloak method="GET" action="{{ route('pm-schedules.scan.resolve', ['machineNumber' => '__machine__']) }}"
                class="mx-auto mt-2 flex max-w-md gap-2" id="pm-scan-manual-form">
                <label for="pm-scan-manual-number" class="sr-only">Nomor mesin</label>
                <input id="pm-scan-manual-number" type="text" required autocomplete="off" placeholder="Contoh: 10001" class="input min-w-0 flex-1 uppercase">
                <x-ui.button type="submit">Continue</x-ui.button>
            </form>
        </div>
    </div>

    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

    <script>
        (function () {
            // Printed machine QR codes encode a full URL (see MachineQrDocx::url()),
            // not a bare machine number, so accept either form here.
            function extractMachineNumber(raw) {
                const value = (raw || '').trim();
                if (!value) return '';

                try {
                    const url = new URL(value);
                    const segments = url.pathname.split('/').filter(Boolean);
                    return decodeURIComponent(segments[segments.length - 1] || '');
                } catch {
                    try {
                        return decodeURIComponent(value);
                    } catch {
                        return value;
                    }
                }
            }

            function goToMachine(rawValue) {
                const machineNumber = extractMachineNumber(rawValue);
                if (!machineNumber) return;

                const template = document.getElementById('pm-scan-manual-form').getAttribute('action');
                window.location.href = template.replace('__machine__', encodeURIComponent(machineNumber));
            }

            document.getElementById('pm-scan-manual-form').addEventListener('submit', function (event) {
                event.preventDefault();
                goToMachine(document.getElementById('pm-scan-manual-number').value);
            });

            document.getElementById('pm-scan-start').addEventListener('click', function () {
                const button = this;
                const status = document.getElementById('pm-scan-status');
                const scanner = new Html5Qrcode('pm-scan-reader');

                button.disabled = true;
                status.textContent = 'Membuka kamera...';

                scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: 250 },
                    function (decodedText) {
                        scanner.stop();
                        goToMachine(decodedText);
                    },
                    function () {
                        // Per-frame scan misses are expected while the camera searches for a code.
                    }
                ).then(function () {
                    status.textContent = 'Kamera aktif. Arahkan ke QR code nomor mesin.';
                }).catch(function () {
                    button.disabled = false;
                    status.textContent = 'Kamera belum dapat digunakan. Izinkan akses kamera di browser, lalu coba lagi.';
                    status.className = 'mb-3 text-sm font-medium text-danger';
                });
            });
        })();
    </script>
@endsection
