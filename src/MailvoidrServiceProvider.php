<?php

namespace Mailvoidr\Laravel;

use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Mailvoidr\Laravel\Client\MailvoidrClient;
use Mailvoidr\Laravel\Transport\MailvoidrTransport;
use Mailvoidr\Laravel\Transport\QueuedJobTracker;

class MailvoidrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mailvoidr.php', 'mailvoidr');

        $this->app->singleton(MailvoidrClient::class, function ($app) {
            $config = $app['config']['mailvoidr'];

            return new MailvoidrClient(
                apiKey: (string) ($config['api_key'] ?? ''),
                baseUrl: (string) ($config['base_url'] ?? MailvoidrDefaults::BASE_URL),
            );
        });

        $this->app->alias(MailvoidrClient::class, 'mailvoidr');
        $this->app->singleton(QueuedJobTracker::class);
    }

    public function boot(): void
    {
        config([
            'mail.mailers.mailvoidr' => [
                'transport' => 'mailvoidr',
            ],
        ]);

        Mail::extend('mailvoidr', function () {
            return new MailvoidrTransport(
                $this->app->make(MailvoidrClient::class),
                $this->app->make(QueuedJobTracker::class),
            );
        });

        $jobs = $this->app->make(QueuedJobTracker::class);
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $jobs->start($event->job));
        Event::listen(
            [JobProcessed::class, JobExceptionOccurred::class],
            fn (JobProcessed|JobExceptionOccurred $event) => $jobs->finish($event->job),
        );

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/mailvoidr.php' => config_path('mailvoidr.php'),
            ], 'mailvoidr-config');
        }
    }
}
