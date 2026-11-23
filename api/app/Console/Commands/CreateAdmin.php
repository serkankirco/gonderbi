<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Panel kullanıcısı oluştur (admin / operasyon / icerik)';

    public function handle(): int
    {
        $name = text('Ad soyad', required: true);
        $email = text('E-posta', required: true, validate: fn ($v) => Validator::make(['e' => $v], ['e' => 'email|unique:users,email'])->fails()
            ? 'Geçersiz veya kayıtlı e-posta' : null);
        $pass = password('Şifre (min 12)', required: true, validate: fn ($v) => strlen($v) < 12 ? 'En az 12 karakter' : null);
        $role = select('Rol', ['admin', 'operasyon', 'icerik'], default: 'admin');

        $user = User::create(['name' => $name, 'email' => $email, 'password' => $pass]);
        $user->assignRole($role);

        $this->info("Oluşturuldu: {$email} ({$role})");

        return self::SUCCESS;
    }
}
