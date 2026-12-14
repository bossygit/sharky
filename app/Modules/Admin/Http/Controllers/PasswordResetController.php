<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Domain\Authorization\Role;
use App\Modules\Admin\Mail\AdminPasswordResetMail;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

/** Mot de passe oublié du back-office : lien par e-mail, à usage unique, valable 60 minutes. */
class PasswordResetController extends Controller
{
    public const MIN_LENGTH = 12;

    public function showRequest(): View
    {
        return view('admin::auth.forgot-password');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $credentials = $this->backOfficeCredentials($data['email']);

        // Recherche du compte et envoi après la réponse : ni le message ni le délai ne
        // révèlent si l'adresse correspond à un compte. Une erreur SMTP est journalisée.
        defer(function () use ($credentials): void {
            Password::sendResetLink($credentials, function (User $user, string $token): void {
                Mail::to($user->email)->send(new AdminPasswordResetMail($this->resetUrl($user, $token)));
            });
        });

        return back()->with('status', 'Si un compte d\'administration correspond à cette adresse, un e-mail vient de lui être envoyé.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('admin::auth.reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'confirmed'],
        ], [
            'password.min' => 'Le mot de passe doit contenir au moins :min caractères.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ]);

        $status = Password::reset(
            $this->backOfficeCredentials($data['email']) + [
                'token' => $data['token'],
                'password' => $data['password'],
            ],
            function (User $user, string $password): void {
                // Nouveau jeton « se souvenir de moi » et sessions ouvertes fermées.
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table'))->where('user_id', $user->id)->delete();
                }
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Ce lien n\'est plus valide. Demandez-en un nouveau.',
            ]);
        }

        return redirect()->route('admin.login')->with('status', 'Mot de passe modifié. Vous pouvez vous connecter.');
    }

    /** Les comptes clients n'ont pas accès à ce parcours. */
    private function backOfficeCredentials(string $email): array
    {
        return ['email' => strtolower(trim($email)), 'role' => Role::backOfficeValues()];
    }

    /** Domaine tiré d'APP_URL, jamais de l'en-tête Host de la requête (lien détournable sinon). */
    private function resetUrl(User $user, string $token): string
    {
        return rtrim((string) config('app.url'), '/')
            .route('admin.password.reset', ['token' => $token, 'email' => $user->email], false);
    }
}
