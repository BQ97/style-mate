<?php

namespace App\Providers;

use App\Support\AiModelCallRecorder;
use App\Support\MockPaymentGateway;
use App\Support\Paginator;
use App\Support\PaymentGateway;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\GeneratingImage;
use Laravel\Ai\Events\ImageFailed;
use Laravel\Ai\Events\ImageGenerated;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\StepFailed;

class AppServiceProvider extends ServiceProvider
{
    public array $bindings = [
        LengthAwarePaginator::class => Paginator::class,
        PaymentGateway::class => MockPaymentGateway::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('database.default') === 'pgsql') {
            putenv('PGGSSENCMODE=disable');
        }

        Validator::extend('mobile', function (string $_attribute, mixed $value): bool {
            return is_string($value) && preg_match('/^1[3-9]\d{9}$/', $value) === 1;
        }, '手机号格式错误');

        Event::listen(PromptingAgent::class, AiModelCallRecorder::onPromptingAgent(...));
        Event::listen(StartingStep::class, AiModelCallRecorder::onStartingStep(...));
        Event::listen(StepCompleted::class, AiModelCallRecorder::onStepCompleted(...));
        Event::listen(StepFailed::class, AiModelCallRecorder::onStepFailed(...));
        Event::listen(GeneratingImage::class, AiModelCallRecorder::onGeneratingImage(...));
        Event::listen(AgentPrompted::class, AiModelCallRecorder::onAgentPrompted(...));
        Event::listen(ImageGenerated::class, AiModelCallRecorder::onImageGenerated(...));
        Event::listen(AgentFailed::class, AiModelCallRecorder::onAgentFailed(...));
        Event::listen(AgentFailedOver::class, AiModelCallRecorder::onAgentFailedOver(...));
        Event::listen(ImageFailed::class, AiModelCallRecorder::onImageFailed(...));
    }
}
