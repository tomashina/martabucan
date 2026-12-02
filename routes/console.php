<?php
use App\Models\User;
use App\Support\PricePublication;
use App\Support\SiteLocale;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('cms:create-admin {--master : Kreiraj zaštićenog master administratora}', function () {
    $name = $this->ask('Ime administratora');
    $email = $this->ask('E-mail');
    $password = $this->secret('Lozinka (najmanje 12 znakova)');
    $validation = Validator::make(compact('name', 'email', 'password'), [
        'name' => 'required|string|max:100', 'email' => 'required|email|unique:users,email', 'password' => 'required|string|min:12',
    ]);
    if ($validation->fails()) { foreach ($validation->errors()->all() as $error) $this->error($error); return 1; }
    $user = new User(compact('name', 'email', 'password') + ['is_admin' => true]);
    $user->is_master = (bool) $this->option('master');
    $user->save();
    $this->info('Administrator je kreiran. Prijava: '.url('/admin/prijava'));
})->purpose('Sigurno kreiranje CMS administratora bez zadane lozinke');

Artisan::command('prices:publish-daily', function (PricePublication $publication) {
    $failed = false;
    foreach (array_keys(SiteLocale::LANGUAGES) as $locale) {
        $version = $publication->publish($locale, ensureToday: true);
        if (!$version) {
            $this->error(strtoupper($locale).': cjenik nije potpun; dnevna XML verzija nije objavljena.');
            $failed = true;
            continue;
        }
        $this->info(strtoupper($locale).': '.$version->filename());
    }
    return $failed ? 1 : 0;
})->purpose('Objavi današnju XML verziju cjenika na oba jezika, bez duplikata');

// First attempt at 00:05 Zagreb time; retry hourly after an outage or incomplete data.
Schedule::command('prices:publish-daily')
    ->hourlyAt(5)
    ->timezone('Europe/Zagreb')
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/prices-daily.log'));
