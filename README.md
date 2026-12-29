# Account email bundle

Confirming an email address, changing it, and resetting a forgotten password, for Symfony apps with Doctrine. Built on [symfonycasts/verify-email-bundle](https://github.com/SymfonyCasts/verify-email-bundle) and [symfonycasts/reset-password-bundle](https://github.com/SymfonyCasts/reset-password-bundle), which sign the links and store the reset tokens. The pages, routes and emails stay in your app.

- A new address only counts once the link sent to it is opened. The old address is told, and reset links still lying in its inbox stop working.
- Asking for a password reset never tells whether an address has an account.
- A limit on the emails one account can ask for, and on the resets one IP address can.
- One set of rules for new passwords.
- Messages in English, Dutch and French.

## Install

```sh
composer require stijnhau/account-email-bundle
```

Needs PHP 8.4 and Symfony 8.1 or later. Without Flex, add `Stijnhau\AccountEmailBundle\StijnhauAccountEmailBundle` to `config/bundles.php`.

Set up the reset-password bundle first (`bin/console make:reset-password`): the bundle needs its `ResetPasswordRequest` entity and repository.

Then your user, and a migration for the new column, `pending_email`:

```php
use Stijnhau\AccountEmailBundle\Model\AccountEmailUserInterface;
use Stijnhau\AccountEmailBundle\Model\PendingEmailTrait;

class User implements UserInterface, AccountEmailUserInterface
{
    use PendingEmailTrait;

    // and getId, getEmail, setEmail, isVerified, setVerified and setPassword
```

And the emails, in one service:

```php
#[AsAlias(AccountMailerInterface::class)]
final readonly class AccountMailer implements AccountMailerInterface
{
    public function sendConfirmation(AccountEmailUserInterface $user, EmailLink $link): void
    {
        $this->mailer->send((new TemplatedEmail())
            ->to($user->getEmail())
            ->subject('Confirm your email address')
            ->htmlTemplate('email/confirm.html.twig')
            ->context(['url' => $link->url, 'expiresIn' => $link->expiresIn()])); // {{ expiresIn|trans }}: "1 hour"
    }

    // sendChangeConfirmation (to the new address), sendEmailChanged (to the old one), sendPasswordReset
}
```

## Use

Everything that can go wrong is an `AccountEmailException`. Its `trans()` and `toMessage()` give the message for the user, `$reason` says which case it is.

### Confirming an address

```php
$confirmer->sendLink($user); // after saving a new user

#[Route('/verify-email/{id}', name: 'app_verify_email')]
public function verify(User $user, Request $request, EmailConfirmer $confirmer, Security $security): Response
{
    try {
        if ($confirmer->confirm($request, $user)) {
            $security->login($user, 'form_login', 'main'); // optional
        }
    } catch (AccountEmailException $e) {
        $this->addFlash('error', $e->toMessage());
    }

    return $this->redirectToRoute('home');
}
```

**Only log someone in when `confirm()` returned true.** False means the address was confirmed before; then nothing about the request was checked, and anyone could have typed that address with someone else's id.

### Changing it

| | |
|---|---|
| `EmailChanger::request($user, $newEmail)` | Mails a link to the new address. Validate the address and ask for the password first. |
| `EmailChanger::resend($user)` | Mails it again. |
| `EmailChanger::confirm($request, $user)` | For the route in the link, `app_confirm_email_change`, which gets the `id` too. If your users log in with their address, renew the session afterwards. |
| `EmailChanger::cancel($user)` | Keeps the old address; the link stops working. |

### A forgotten password

| | |
|---|---|
| `PasswordReset::sendLink($email, $request->getClientIp())` | Mails a link if there is such an account, and says nothing either way. Throws `TooManyResets` when that IP address asked too often. |
| `PasswordReset::expiresIn()` | How long a link works, for the page after it. |
| `PasswordReset::userFor($token)` | Checks the link, before showing the form. |
| `PasswordReset::reset($token, $plainPassword)` | Sets the password and uses up the link. Also confirms the address, and cancels a change of address. |

The rules, the same in every app:

- A link works for 1 hour.
- An account can get another one after 15 minutes.
- An IP address can ask 5 times an hour.

They are defaults for `symfonycasts_reset_password` and for a `framework.rate_limiter` named `password_reset`, so don't use that name for something else. In tests, give that limiter a `storage_service` of your own.

### A new password

Put the `NewPassword` constraint wherever a password is chosen: signing up, changing it and resetting it.

```php
use Stijnhau\AccountEmailBundle\Validator\NewPassword;

$builder->add('plainPassword', PasswordType::class, ['mapped' => false, 'constraints' => [new NewPassword()]]);
```

It wants at least 12 characters, Symfony's `PasswordStrength` (medium: a few unrelated words, or 13 random characters), and a password that is not in a known data breach (`NotCompromisedPassword`, skipped when that service is down). Existing passwords keep working.

## Configuration

The defaults:

```yaml
# config/packages/stijnhau_account_email.yaml
stijnhau_account_email:
    user_class: App\Entity\User
    confirm_route: app_verify_email            # gets the user's id, in the path or the query
    change_route: app_confirm_email_change     # the same
    reset_route: app_reset_password            # gets the token
    limiter: ~                                 # one of framework.rate_limiter, such as 3 per hour
```

The limiter counts the emails a user asks for themselves: a change of address, and sending a link again.

## Tests

```sh
composer install
vendor/bin/phpunit
```
