<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\AccountEmailBundle\AccountMailerInterface;
use Stijnhau\AccountEmailBundle\DefaultAccountMailer;
use Stijnhau\AccountEmailBundle\EmailChanger;
use Stijnhau\AccountEmailBundle\EmailConfirmer;
use Stijnhau\AccountEmailBundle\PasswordReset;
use Stijnhau\AccountEmailBundle\StijnhauAccountEmailBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use SymfonyCasts\Bundle\ResetPassword\SymfonyCastsResetPasswordBundle;
use SymfonyCasts\Bundle\VerifyEmail\SymfonyCastsVerifyEmailBundle;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** Per environment; only "test" has a mailer of its own. */
    private const array EMAILS = [
        'test' => [],
        'default_mailer' => [],
        'own_design' => ['from' => 'Pit Wall <pit@app.test>', 'layout' => 'layout.html.twig', 'notify_old_address' => false],
    ];

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new SymfonyCastsResetPasswordBundle();
        yield new SymfonyCastsVerifyEmailBundle();
        yield new StijnhauAccountEmailBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_account_email_bundle_tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_account_email_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'router' => ['utf8' => true, 'default_uri' => 'https://app.test'],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'nl', 'fr'],
            'mailer' => ['dsn' => 'null://null', 'headers' => ['From' => 'default@app.test']],
            'translator' => ['fallbacks' => ['en']],
            'validation' => ['not_compromised_password' => ['enabled' => true]], // off in tests by default
            'http_client' => ['mock_response_factory' => BreachedPasswords::class],
            'rate_limiter' => ['password_reset' => [
                'storage_service' => InMemoryStorage::class,
                'lock_factory' => null,
            ], 'account_email' => [
                'policy' => 'fixed_window',
                'limit' => 2,
                'interval' => '1 hour',
                'storage_service' => InMemoryStorage::class,
                'lock_factory' => null,
            ]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
            'orm' => ['mappings' => ['Test' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__, 'prefix' => __NAMESPACE__]]],
        ]);
        $container->extension('security', [
            'password_hashers' => [User::class => 'plaintext'],
            'providers' => ['users' => ['entity' => ['class' => User::class, 'property' => 'email']]],
            'firewalls' => ['main' => ['provider' => 'users']],
        ]);
        $container->extension('symfonycasts_reset_password', ['request_password_repository' => ResetRequestRepository::class]);
        $container->extension('stijnhau_account_email', ['user_class' => User::class, 'limiter' => 'account_email', 'emails' => ['app_name' => 'Pit & Wall'] + self::EMAILS[$this->environment]]);

        $services = $container->services();
        $services->set(InMemoryStorage::class);
        $services->set(BreachedPasswords::class)->public();
        $services->set(MessageLoggerListener::class)->public()->tag('kernel.event_subscriber');
        $services->set(Outbox::class)->public();
        if ('test' === $this->environment) {
            $services->alias(AccountMailerInterface::class, Outbox::class);
        }
        $services->alias('test.default_mailer', DefaultAccountMailer::class)->public();
        $services->set(ResetRequestRepository::class)->autowire()->tag('doctrine.repository_service');
        // Nothing here injects them, so the container would drop them.
        $services->alias('test.confirmer', EmailConfirmer::class)->public();
        $services->alias('test.changer', EmailChanger::class)->public();
        $services->alias('test.reset', PasswordReset::class)->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('app_verify_email', '/confirm/{id}');
        $routes->add('app_confirm_email_change', '/change');
        $routes->add('app_reset_password', '/reset/{token}');
    }
}
