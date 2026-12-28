<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Services\Totp;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cloud:admin-totp', function () {
    $secret = Totp::secret();
    $this->line('CLOUD_ADMIN_TOTP_SECRET='.$secret);
    $this->line('OTPAUTH_URI: '.Totp::uri('admin', $secret));
    $this->comment('Add this key to Google Authenticator (Enter setup key), put the CLOUD_ADMIN_TOTP_SECRET value in cloud/.env, then run php artisan config:cache.');
});
