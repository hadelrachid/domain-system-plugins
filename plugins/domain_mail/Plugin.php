<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mail;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\domain_mail\Contracts\MailConfigStoreInterface;
use DomainSystem\Plugins\domain_mail\Contracts\MailLogRepositoryInterface;
use DomainSystem\Plugins\domain_mail\Controllers\MailAdminController;
use DomainSystem\Plugins\domain_mail\Services\MailConfigStore;
use DomainSystem\Plugins\domain_mail\Services\MailLogRepository;
use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * Plugin DomainMail v1.0.0 — Central SMTP Autenticado & Monitor Global de Envios.
 *
 * Configura e criptografa (AES-256-GCM) as credenciais SMTP consumidas pelo `core.mailer`
 * em todo o DomainSystem (DomainDrop, DomainCommerce, Auth e Disputas).
 */
class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.session');
        if (method_exists($os, 'optionalLink')) {
            $os->optionalLink('core.mailer');
        }
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(MailConfigStoreInterface::class, static fn () => new MailConfigStore());
        $runtime->singleton(MailLogRepositoryInterface::class, static fn () => new MailLogRepository());

        $runtime->singleton(MailAdminController::class, static function () use ($runtime): MailAdminController {
            $mailer = null;
            try {
                $resolved = $runtime->getLink('core.mailer');
                if ($resolved instanceof EmailSenderInterface) {
                    $mailer = $resolved;
                }
            } catch (Throwable $e) {
                $mailer = null;
            }

            return new MailAdminController(
                configStore: $runtime->make(MailConfigStoreInterface::class),
                logRepo: $runtime->make(MailLogRepositoryInterface::class),
                session: $runtime->getLink('core.session'),
                mailer: $mailer
            );
        });

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/admin/mail', [MailAdminController::class, 'index'], 'domain_mail', ['admin']);
            $router->addRoute('POST', '/admin/mail/save', [MailAdminController::class, 'save'], 'domain_mail', ['admin']);
            $router->addRoute('POST', '/admin/mail/test', [MailAdminController::class, 'sendTest'], 'domain_mail', ['admin']);
            $router->addRoute('POST', '/admin/mail/log/clear', [MailAdminController::class, 'clearLog'], 'domain_mail', ['admin']);
        });

        $session = $runtime->getLink('core.session');
        $runtime->onHook('admin.menu', static function (array $menu) use ($session): array {
            $role = strtolower((string)$session->get('user_role', 'admin'));
            if ($role === 'admin') {
                $menu[] = [
                    'title' => 'DomainMail (SMTP)',
                    'url'   => '/admin/mail',
                    'icon'  => '📧',
                ];
            }
            return $menu;
        });
    }
}
