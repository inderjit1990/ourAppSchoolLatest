<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Suspended — {{ $tenant->school_name ?? 'School Portal' }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen p-4">
    <div class="max-w-md w-full bg-white rounded-2xl shadow-sm border border-red-200 p-8 text-center">
        <div class="w-16 h-16 rounded-2xl bg-red-100 text-red-600 flex items-center justify-center text-3xl mx-auto mb-6">
            🚫
        </div>
        <h1 class="text-2xl font-bold text-gray-900">Account Suspended</h1>
        <p class="mt-3 text-sm text-gray-600">
            Access to <strong>{{ $tenant->school_name }}</strong> has been suspended by the platform administrator.
        </p>
        <p class="mt-4 text-xs text-gray-500">
            Please contact support at <a href="mailto:support@schoolsaas.test" class="text-blue-600 underline">support@schoolsaas.test</a> to restore access.
        </p>
    </div>
</body>
</html>
