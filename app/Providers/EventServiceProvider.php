<?php

namespace App\Providers;

use App\Listeners\CerrarSmtpTrasEnvio;
use App\Listeners\CorreoArbolHtmlBase64;
use App\Listeners\FrenarMigrateEnHorarioDeVenta;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        MessageSending::class => [
            CorreoArbolHtmlBase64::class,
        ],
        MessageSent::class => [
            CerrarSmtpTrasEnvio::class,
        ],
        CommandStarting::class => [
            FrenarMigrateEnHorarioDeVenta::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents()
    {
        return false;
    }
}
