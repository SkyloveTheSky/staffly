<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installation — Gestion RH</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #172033; background: #f3f5f9; }
        body { margin: 0; padding: 2rem 1rem; }
        main { max-width: 760px; margin: auto; }
        section, .notice { background: #fff; border: 1px solid #edf0f4; border-radius: 16px; padding: 1.25rem; margin: 1rem 0; }
        h1, h2 { margin-top: 0; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem; }
        label { display: block; font-weight: 600; margin-bottom: .35rem; }
        input, select { box-sizing: border-box; width: 100%; padding: .65rem; border: 1px solid #edf0f4; border-radius: 8px; }
        .field { margin-bottom: 1rem; }
        .status { padding: .35rem 0; }
        .ok { color: #176b3a; } .fail { color: #a61b1b; } .optional { color: #596579; }
        .error { color: #a61b1b; margin: .5rem 0; }
        button { border: 0; border-radius: 8px; padding: .8rem 1.2rem; background: #261fb3; color: white; font-weight: 700; cursor: pointer; }
        button:disabled { background: #8d93a7; cursor: not-allowed; }
        small { color: #596579; }
    </style>
</head>
<body>
<main>
    <h1>Installation de Gestion RH</h1>
    <p>Configurez la base de données, l’entreprise et le premier compte administrateur.</p>

    <section>
        <h2>Vérifications du serveur</h2>
        @foreach ($checks as $check)
            <div class="status {{ $check['passed'] ? 'ok' : ($check['required'] ? 'fail' : 'optional') }}">
                {{ $check['passed'] ? '✓' : ($check['required'] ? '✗' : '•') }}
                {{ $check['label'] }}
                @unless ($check['required'])
                    <small>(facultatif)</small>
                @endunless
            </div>
        @endforeach
        @error('preflight') <p class="error">{{ $message }}</p> @enderror
        @error('installer') <p class="error">{{ $message }}</p> @enderror
    </section>

    <form method="post" action="{{ route('installer.store') }}">
        @csrf
        <section>
            <h2>Application</h2>
            <div class="grid">
                <div class="field">
                    <label for="app_name">Nom de l’application</label>
                    <input id="app_name" name="app_name" value="{{ old('app_name', 'Gestion RH') }}" required maxlength="100">
                    @error('app_name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="app_url">Adresse de l’application</label>
                    <input id="app_url" name="app_url" type="url" value="{{ old('app_url', request()->getSchemeAndHttpHost()) }}" required>
                    @error('app_url') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="app_locale">Langue</label>
                    <select id="app_locale" name="app_locale">
                        <option value="fr" @selected(old('app_locale', 'fr') === 'fr')>Français</option>
                        <option value="en" @selected(old('app_locale') === 'en')>English</option>
                    </select>
                </div>
                <div class="field">
                    <label for="app_timezone">Fuseau horaire</label>
                    <input id="app_timezone" name="app_timezone" value="{{ old('app_timezone', 'Indian/Antananarivo') }}" required>
                    @error('app_timezone') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section>
            <h2>Base de données</h2>
            <div class="field">
                <label for="db_connection">Type de base</label>
                <select id="db_connection" name="db_connection">
                    <option value="sqlite" @selected(old('db_connection', 'sqlite') === 'sqlite')>SQLite (fichier local)</option>
                    <option value="mysql" @selected(old('db_connection') === 'mysql')>MySQL / MariaDB</option>
                </select>
            </div>
            <p><small>Pour MySQL/MariaDB, créez d’abord une base vide et un utilisateur dans le panneau de votre hébergeur.</small></p>
            <div class="grid">
                <div class="field">
                    <label for="db_host">Hôte MySQL</label>
                    <input id="db_host" name="db_host" value="{{ old('db_host', '127.0.0.1') }}" autocomplete="off">
                    @error('db_host') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="db_port">Port MySQL</label>
                    <input id="db_port" name="db_port" type="number" min="1" max="65535" value="{{ old('db_port', '3306') }}">
                    @error('db_port') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="db_database">Nom de la base MySQL</label>
                    <input id="db_database" name="db_database" value="{{ old('db_database') }}" autocomplete="off">
                    @error('db_database') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="db_username">Utilisateur MySQL</label>
                    <input id="db_username" name="db_username" value="{{ old('db_username') }}" autocomplete="username">
                    @error('db_username') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="db_password">Mot de passe MySQL</label>
                    <input id="db_password" name="db_password" type="password" autocomplete="new-password">
                    @error('db_password') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
            @error('db_connection') <p class="error">{{ $message }}</p> @enderror
        </section>

        <section>
            <h2>Entreprise et premier administrateur</h2>
            <div class="grid">
                <div class="field">
                    <label for="company_name">Nom de l’entreprise</label>
                    <input id="company_name" name="company_name" value="{{ old('company_name') }}" required>
                    @error('company_name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="admin_name">Nom de l’administrateur</label>
                    <input id="admin_name" name="admin_name" value="{{ old('admin_name') }}" required>
                    @error('admin_name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="admin_first_name">Prénom</label>
                    <input id="admin_first_name" name="admin_first_name" value="{{ old('admin_first_name') }}" required>
                    @error('admin_first_name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="admin_email">Adresse e-mail</label>
                    <input id="admin_email" name="admin_email" type="email" value="{{ old('admin_email') }}" autocomplete="email" required>
                    @error('admin_email') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="admin_phone">Téléphone</label>
                    <input id="admin_phone" name="admin_phone" value="{{ old('admin_phone') }}" required>
                    @error('admin_phone') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="admin_password">Mot de passe (12 caractères minimum)</label>
                    <input id="admin_password" name="admin_password" type="password" autocomplete="new-password" required minlength="12">
                    @error('admin_password') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="admin_password_confirmation">Confirmer le mot de passe</label>
                    <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" autocomplete="new-password" required minlength="12">
                </div>
            </div>
        </section>

        <button type="submit" @disabled(! $canInstall)>Installer l’application</button>
    </form>
</main>
</body>
</html>
