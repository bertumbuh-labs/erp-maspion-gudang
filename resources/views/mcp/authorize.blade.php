<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Izinkan Claude · ERP Gudang Bahan</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-ingot text-graphite antialiased">
    <main class="flex min-h-dvh items-start md:items-center md:justify-center md:p-6">
        <section class="w-full border-t border-rule bg-sheet p-6 md:w-auth md:rounded-panel md:border" aria-labelledby="authorize-title">
            <x-brand size="lg" />

            <h1 id="authorize-title" class="mt-6 mb-4 type-page-title">Izinkan Claude membaca data ERP Gudang Bahan?</h1>

            <p class="type-body">
                Claude akan bisa membaca stok, order, kedatangan, dan pemakaian.
                <strong class="font-semibold">Claude tidak bisa mengubah data apa pun.</strong>
            </p>

            <p class="mt-4 type-small">Masuk sebagai {{ $user->name }} ({{ $user->username }}).</p>

            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row">
                <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <x-button type="submit" variant="secondary" class="w-full">Tolak</x-button>
                </form>

                <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                    @csrf
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <x-button type="submit" variant="primary" class="w-full">Izinkan</x-button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>
