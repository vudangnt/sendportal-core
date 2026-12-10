<?php

declare(strict_types=1);

namespace Sendportal\Base\Routes;

use Illuminate\Routing\Router;
use Sendportal\Base\Http\Controllers\TemplatesController;

class WebRoutes
{
    public function sendportalPublicWebRoutes(): callable
    {
        return function () {
            /** @var Router $this */
            $this->name('sendportal.')->namespace('\Sendportal\Base\Http\Controllers')->group(static function (
                Router $appRouter
            ) {
                // Subscriptions
                $appRouter->name('subscriptions.')->namespace('Subscriptions')->prefix('subscriptions')->group(static function (
                    Router $subscriptionController
                ) {
                    $subscriptionController->get('unsubscribe/{messageHash}', 'SubscriptionsController@unsubscribe')
                        ->name('unsubscribe');
                    // RFC 8058 one-click: mail clients POST here with no cookies or CSRF token.
                    $subscriptionController->post('unsubscribe/{messageHash}', 'SubscriptionsController@unsubscribeOneClick')
                        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class)
                        ->name('unsubscribe.one-click');
                    $subscriptionController->get(
                        'subscribe/{messageHash}',
                        'SubscriptionsController@subscribe'
                    )->name('subscribe');
                    $subscriptionController->put(
                        'subscriptions/{messageHash}',
                        'SubscriptionsController@update'
                    )->name('update');
                });

                // Webview.
                $appRouter->name('webview.')->prefix('webview')->namespace('Webview')->group(static function (
                    Router $webviewRouter
                ) {
                    $webviewRouter->get('{messageHash}', 'WebviewController@show')->name('show');
                });
            });
        };
    }

    public function sendportalWebRoutes(): callable
    {
        return function () {
            /** @var Router $this */
            $this->name('sendportal.')->namespace('\Sendportal\Base\Http\Controllers')->group(static function (
                Router $appRouter
            ) {

                // Dashboard.
                $appRouter->get('/', 'DashboardController@index')->name('dashboard');

                // Campaigns.
                $appRouter->post('campaigns/recipient-count', 'Campaigns\CampaignRecipientCountController')
                    ->middleware('throttle:30,1')
                    ->name('campaigns.recipientCount');
                $appRouter->resource('campaigns', 'Campaigns\CampaignsController')->except(['show', 'destroy']);
                $appRouter->name('campaigns.')->prefix('campaigns')->namespace('Campaigns')->group(static function (
                    Router $campaignRouter
                ) {
                    $campaignRouter->get('sent', 'CampaignsController@sent')->name('sent');
                    $campaignRouter->get('{id}', 'CampaignsController@show')->name('show');
                    $campaignRouter->get('{id}/preview', 'CampaignsController@preview')->name('preview');
                    $campaignRouter->put('{id}/send', 'CampaignDispatchController@send')->name('send');
                    $campaignRouter->get('{id}/status', 'CampaignsController@status')->name('status');
                    $campaignRouter->post('{id}/test', 'CampaignTestController@handle')->name('test');

                    $campaignRouter->get(
                        '{id}/confirm-delete',
                        'CampaignDeleteController@confirm'
                    )->name('destroy.confirm');
                    $campaignRouter->delete('{id}', 'CampaignDeleteController@destroy')->name('destroy');

                    $campaignRouter->get('{id}/duplicate', 'CampaignDuplicateController@duplicate')->name('duplicate');

                    $campaignRouter->get('{id}/confirm-cancel', 'CampaignCancellationController@confirm')->name('confirm-cancel');
                    $campaignRouter->post('{id}/cancel', 'CampaignCancellationController@cancel')->name('cancel');

                    $campaignRouter->get('{id}/report', 'CampaignReportsController@index')->name('reports.index');
                    $campaignRouter->get('{id}/report/recipients', 'CampaignReportsController@recipients')
                        ->name('reports.recipients');
                    $campaignRouter->get('{id}/report/recipients/export', 'CampaignReportsController@recipientsExport')
                        ->name('reports.recipients.export');
                    $campaignRouter->get('{id}/report/opens', 'CampaignReportsController@opens')->name('reports.opens');
                    $campaignRouter->get(
                        '{id}/report/clicks',
                        'CampaignReportsController@clicks'
                    )->name('reports.clicks');
                    $campaignRouter->post(
                        '{id}/report/messages/tag',
                        'CampaignReportsController@bulkTag'
                    )->name('reports.bulk-tag');
                    $campaignRouter->get('{id}/report/unsubscribes', 'CampaignReportsController@unsubscribes')
                        ->name('reports.unsubscribes');
                    $campaignRouter->get(
                        '{id}/report/bounces',
                        'CampaignReportsController@bounces'
                    )->name('reports.bounces');
                    $campaignRouter->get(
                        '{id}/report/template',
                        'CampaignReportsController@template'
                    )->name('reports.template');
                });

                // Messages.
                $appRouter->name('messages.')->prefix('messages')->group(static function (Router $messageRouter) {
                    $messageRouter->get('/', 'MessagesController@index')->name('index');
                    $messageRouter->get('draft', 'MessagesController@draft')->name('draft');
                    $messageRouter->get('{id}/show', 'MessagesController@show')->name('show');
                    $messageRouter->post('send', 'MessagesController@send')->name('send');
                    $messageRouter->delete('{id}/delete', 'MessagesController@delete')->name('delete');
                    $messageRouter->post('send-selected', 'MessagesController@sendSelected')->name('send-selected');
                });

                // Transactional Messages.
                $appRouter->name('transactional.')->prefix('transactional')->group(static function (Router $transactionalRouter) {
                    $transactionalRouter->get('/', 'TransactionalMessagesController@index')->name('index');
                    $transactionalRouter->get('{id}', 'TransactionalMessagesController@show')
                        ->where('id', '[0-9]+')
                        ->name('show');
                });

                // Email Services.
                $appRouter->name('email_services.')->prefix('email-services')->namespace('EmailServices')->group(static function (
                    Router $servicesRouter
                ) {
                    $servicesRouter->get('/', 'EmailServicesController@index')->name('index');
                    $servicesRouter->get('create', 'EmailServicesController@create')->name('create');
                    $servicesRouter->get('type/{id}', 'EmailServicesController@emailServicesTypeAjax')->name('ajax');
                    $servicesRouter->post('/', 'EmailServicesController@store')->name('store');
                    $servicesRouter->get('{id}/edit', 'EmailServicesController@edit')->name('edit');
                    $servicesRouter->put('{id}', 'EmailServicesController@update')->name('update');
                    $servicesRouter->delete('{id}', 'EmailServicesController@delete')->name('delete');

                    $servicesRouter->get('{id}/test', 'TestEmailServiceController@create')->name('test.create');
                    $servicesRouter->post('{id}/test', 'TestEmailServiceController@store')->name('test.store');
                });
                // Locations
                $appRouter->resource('locations', 'Locations\LocationsController')->except(['show']);

                // Tags.
                $appRouter->get('tags/search', 'Tags\TagSearchController')->name('tags.search');
                $appRouter->resource('tags', 'Tags\TagsController')->except(['show']);

                // Skills.
                $appRouter->resource('skills', 'Skills\SkillsController')->except(['show']);

                // Industries.
                $appRouter->resource('industries', 'Industries\IndustriesController')->except(['show']);

                // Levels.
                $appRouter->resource('levels', 'Levels\LevelsController')->except(['show']);

                // Templates - named routes BEFORE resource to avoid {id} conflict.
                $appRouter->name('templates.')->prefix('templates')->group(static function (
                    Router $templateRouter
                ) {
                    $templateRouter->get('api/market', 'TemplatesController@market')->name('market');
                    $templateRouter->get('api/market/{id}', 'TemplatesController@marketDesign')->name('market.design');

                    $templateRouter->get('import/import', [TemplatesController::class, 'showImportForm'])->name('import');
                    $templateRouter->post('import/process', [TemplatesController::class, 'importJson'])->name('import.process');

                    $templateRouter->get('export/{id}', [TemplatesController::class, 'exportJson'])->name('export');

                    $templateRouter->get('{id}/duplicate', 'TemplatesController@duplicate')->name('duplicate');
                });

                $appRouter->resource('templates', 'TemplatesController');

                // Transactional Templates (workspace-scoped).
                $appRouter->name('templates.transactional.')
                    ->prefix('templates/transactional')
                    ->namespace('Transactional')
                    ->group(static function (Router $r) {
                        $r->get('/', 'TransactionalTemplatesController@index')->name('index');
                        $r->get('defaults', 'TransactionalTemplatesController@browseDefaults')->name('defaults');
                        $r->post('clone/{code}', 'TransactionalTemplatesController@clone')->name('clone');
                        $r->get('create', 'TransactionalTemplatesController@create')->name('create');
                        $r->post('/', 'TransactionalTemplatesController@store')->name('store');
                        $r->get('{id}/edit', 'TransactionalTemplatesController@edit')->name('edit');
                        $r->put('{id}', 'TransactionalTemplatesController@update')->name('update');
                        $r->delete('{id}', 'TransactionalTemplatesController@destroy')->name('destroy');
                        $r->post('{id}/test', 'TransactionalTemplatesController@test')
                          ->middleware('throttle:10,1')
                          ->name('test');
                    });

                // Subscribers.
                $appRouter->name('subscribers.')->prefix('subscribers')->namespace('Subscribers')->group(static function (
                    Router $subscriberRouter
                ) {
                    $subscriberRouter->get('export', 'SubscribersController@export')->name('export');
                    $subscriberRouter->get('import', 'SubscribersImportController@show')->name('import');
                    $subscriberRouter->post('import', 'SubscribersImportController@store')->name('import.store');
                    $subscriberRouter->delete('destroy-all', 'SubscribersController@destroyAllByIds')->name('destroy-all');
                });
                $appRouter->resource('subscribers', 'Subscribers\SubscribersController');

            });
        };
    }
}
