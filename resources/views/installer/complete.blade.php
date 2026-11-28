<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installation terminée — Gestion RH</title>
    <style>
        body { margin: 0; padding: 3rem 1rem; background: #f3f5f9; color: #172033; font-family: system-ui, sans-serif; }
        main { max-width: 620px; margin: auto; padding: 2rem; background: #fff; border: 1px solid #dfe4ec; border-radius: 12px; }
        a { display: inline-block; margin-top: 1rem; padding: .8rem 1.2rem; border-radius: 6px; background: #261fb3; color: #fff; text-decoration: none; }
        .warning { color: #8a4b00; }
    </style>
</head>
<body>
<main>
    <h1>Installation terminée</h1>
    <p>La base de données est prête et le compte administrateur a été créé.</p>
    @if ($storageWarning)
        <p class="warning">{{ $storageWarning }}</p>
    @endif
    <a href="{{ route('admin.login') }}">Accéder à la connexion administrateur</a>
</main>
</body>
</html>
