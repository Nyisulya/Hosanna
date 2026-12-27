<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inasasisha Ukurasa - {{ config('app.name', 'Hosanna Church') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-blue-50 min-h-screen flex items-center justify-center px-4">
    <div class="max-w-md w-full bg-white rounded-2xl shadow-lg p-8 text-center">
        <h1 class="text-xl font-bold text-blue-900 mb-2">Ukurasa Umesasishwa</h1>
        <p class="text-gray-600 text-sm mb-6">
            Muda wa kikao cha fomu uliisha kidogo. Bonyeza hapa chini kurudi na kuendelea bila tatizo.
        </p>
        <a href="{{ url()->previous() ?: url('/') }}"
           class="inline-block w-full bg-blue-700 hover:bg-blue-800 text-white font-semibold py-3 rounded-lg transition">
            Rudi Nyuma
        </a>
    </div>
</body>
</html>
