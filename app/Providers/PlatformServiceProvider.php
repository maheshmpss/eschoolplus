<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Access\Console\AnalyzeExternalGrantsCommand;
use App\Domain\Identity\Access\Console\ReconcileGrantsCommand;
use App\Domain\Identity\Etl\Console\LoadIdentityCommand;
use App\Domain\Identity\Etl\Console\LoadStudentCredentialsCommand;
use App\Domain\Identity\Etl\Console\VerifyLoadCommand;
use App\Support\Audit\Listeners\AuthEventSubscriber;
use App\Support\Etl\Console\FieldMapCommand;
use App\Support\Etl\Console\InstallLegacySampleCommand;
use App\Support\Etl\Console\ProfileLegacyCommand;
use App\Support\Integrations\Fcm\FcmSender;
use App\Support\Integrations\Fcm\StubFcmSender;
use App\Support\Integrations\Sms\SmsGateway;
use App\Support\Integrations\Sms\StubSmsGateway;
use App\Support\Notifications\ChannelRegistry;
use App\Support\Notifications\Channels\DatabaseChannel;
use App\Support\Notifications\Channels\FcmChannel;
use App\Support\Notifications\Channels\MailChannel;
use App\Support\Notifications\Channels\SmsChannel;
use App\Support\Rbac\Policies\SchoolPolicy;
use App\Support\Rbac\Roles;
use App\Support\Sequence\SequenceService;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Slice 0 platform primitives into the container and the framework.
 * Later slices consume these bindings; they never re-implement them (re-implementing
 * a Part C primitive is an Architecture-gate failure).
 */
class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request/process.
        $this->app->singleton(TenantContext::class);

        // Sequence allocator (D-2 fix) over the default DB connection.
        $this->app->singleton(SequenceService::class, fn ($app) => new SequenceService(
            $app['db']->connection(),
            $app->make(TenantContext::class),
        ));

        // Integration adapters — STUBS in Slice 0, swapped via config later.
        $this->app->bind(SmsGateway::class, fn () => match (config('platform.notifications.sms')) {
            default => new StubSmsGateway,
        });
        $this->app->bind(FcmSender::class, fn () => match (config('platform.notifications.fcm')) {
            default => new StubFcmSender,
        });

        // Notification channel registry, keyed by channel name.
        $this->app->singleton(ChannelRegistry::class, function ($app) {
            $registry = new ChannelRegistry;
            $registry->register(new MailChannel($app->make(Mailer::class)));
            $registry->register(new SmsChannel($app->make(SmsGateway::class)));
            $registry->register(new FcmChannel($app->make(FcmSender::class)));
            $registry->register(new DatabaseChannel);

            return $registry;
        });
    }

    public function boot(): void
    {
        // Deny-by-default with a single super-admin override (B.1#2). No other
        // place grants blanket access.
        Gate::before(fn ($user) => $user->hasRole(Roles::SUPER_ADMIN) ? true : null);

        // Domain policies.
        Gate::policy(School::class, SchoolPolicy::class);

        // Structured auth-event capture.
        Event::subscribe(AuthEventSubscriber::class);

        // Horizon dashboard is super-admin only.
        Gate::define('viewHorizon', fn ($user) => $user->hasRole(Roles::SUPER_ADMIN));

        if ($this->app->runningInConsole()) {
            $this->commands([
                ProfileLegacyCommand::class,
                FieldMapCommand::class,
                InstallLegacySampleCommand::class,
                ReconcileGrantsCommand::class,
                AnalyzeExternalGrantsCommand::class,
                LoadIdentityCommand::class,
                VerifyLoadCommand::class,
                LoadStudentCredentialsCommand::class,
            ]);
        }
    }
}
