<?php

declare(strict_types=1);

namespace Stijnhau\AccountEmailBundle;

use Stijnhau\AccountEmailBundle\Internal\EmailAllowance;
use Stijnhau\AccountEmailBundle\Internal\LinkSigner;
use Stijnhau\AccountEmailBundle\Internal\UserFinder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * stijnhau_account_email:
 *     user_class: App\Entity\User
 *     confirm_route: app_verify_email          # where the links in the emails go; both get {id}
 *     change_route: app_confirm_email_change
 *     reset_route: app_reset_password          # gets {token}
 *     limiter: ~                               # a framework.rate_limiter name: emails asked for per account
 *     emails:                                  # the bundle's own emails
 *         app_name: ~                          # the app's name for its users; turns them on
 *         from: ~                              # "My App <no-reply@example.com>"; default: the mailer's
 *         layout: '@StijnhauAccountEmail/layout.html.twig' # needs a block called content
 *         notify_old_address: true             # after a change of address
 *
 * Or the app writes the emails, in a service of its own, which always wins:
 * #[AsAlias(AccountMailerInterface::class)].
 */
final class StijnhauAccountEmailBundle extends AbstractBundle
{
    private const string RESET_REQUESTS = 'stijnhau_account_email.reset_requests';

    private const string RESET_LIMITER = 'password_reset';

    protected string $extensionAlias = 'stijnhau_account_email';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->defaultValue('App\Entity\User')->cannotBeEmpty()->end()
                ->scalarNode('confirm_route')->defaultValue('app_verify_email')->cannotBeEmpty()->end()
                ->scalarNode('change_route')->defaultValue('app_confirm_email_change')->cannotBeEmpty()->end()
                ->scalarNode('reset_route')->defaultValue('app_reset_password')->cannotBeEmpty()->end()
                ->scalarNode('limiter')->defaultNull()->end()
                ->arrayNode('emails')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('app_name')->defaultNull()->end()
                        ->scalarNode('from')->defaultNull()->end()
                        ->scalarNode('layout')->defaultValue('@StijnhauAccountEmail/layout.html.twig')->cannotBeEmpty()->end()
                        ->booleanNode('notify_old_address')->defaultTrue()->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // The same rules in every app. Prepended, so an app's own config wins (its tests need another storage).
        $builder->prependExtensionConfig('symfonycasts_reset_password', [
            'lifetime' => 3600, // how long a link works
            'throttle_limit' => 900, // how soon an account can get another one
        ]);
        $builder->prependExtensionConfig('framework', ['rate_limiter' => [
            // Requests per IP address, so that nobody mails many accounts.
            self::RESET_LIMITER => ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 hour'],
        ]]);

        foreach ($builder->getExtensionConfig('symfonycasts_reset_password') as $config) {
            if (isset($config['request_password_repository'])) {
                $builder->setAlias(self::RESET_REQUESTS, $config['request_password_repository']);
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services()->defaults()->private();
        $entityManager = service('doctrine.orm.entity_manager');

        if (null !== $config['emails']['app_name']) {
            $services->set(DefaultAccountMailer::class)
                ->args([
                    service('mailer.mailer'),
                    service('translator'),
                    $config['emails']['app_name'],
                    $config['emails']['from'],
                    $config['emails']['layout'],
                    $config['emails']['notify_old_address'],
                    '%kernel.enabled_locales%',
                ]);
            $services->alias(AccountMailerInterface::class, DefaultAccountMailer::class);
        }

        $services->set(UserFinder::class)->args([$entityManager, $config['user_class']]);
        $services->set(LinkSigner::class)->args([service(VerifyEmailHelperInterface::class)]);
        $services->set(EmailAllowance::class)
            ->args([null === $config['limiter'] ? null : service('limiter.'.$config['limiter'])]);

        $services->set(EmailConfirmer::class)
            ->args([
                service(LinkSigner::class),
                service(AccountMailerInterface::class),
                service(EmailAllowance::class),
                $entityManager,
                $config['confirm_route'],
            ]);

        $services->set(EmailChanger::class)
            ->args([
                service(LinkSigner::class),
                service(AccountMailerInterface::class),
                service(EmailAllowance::class),
                service(UserFinder::class),
                $entityManager,
                $config['change_route'],
                service(self::RESET_REQUESTS),
            ]);

        $services->set(PasswordReset::class)
            ->args([
                service(ResetPasswordHelperInterface::class),
                service(AccountMailerInterface::class),
                service(UserFinder::class),
                service('security.user_password_hasher'),
                $entityManager,
                service('router'),
                $config['reset_route'],
                service('limiter.'.self::RESET_LIMITER),
            ]);
    }
}
