<?php
declare(strict_types=1);

namespace App;

use App\Middleware\HostHeaderMiddleware;
use App\Middleware\RequestIdMiddleware;
use App\Service\Health\DatabaseHealthCheck;
use App\Service\Health\HealthCheckService;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;

/**
 * Application setup: bootstrap, middleware, DI container, events.
 */
class Application extends BaseApplication
{
    /**
     * Bootstrap.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        parent::bootstrap();

        // No implicit Table classes: every table must have an explicit class.
        FactoryLocator::add(
            'Table',
            (new TableLocator())->allowFallbackClass(false),
        );
    }

    /**
     * Global middleware, outermost first.
     *
     * CSRF is NOT global: it is applied to the web route scope in config/routes.php
     * so token-authenticated /api routes are not affected.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue.
     * @return \Cake\Http\MiddlewareQueue
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            // Outermost: every response, including error responses, gets X-Request-Id.
            ->add(new RequestIdMiddleware())
            // Converts exceptions into HTML pages or, for /api/*, the JSON error envelope.
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))
            // Host header validation (Host header injection protection).
            ->add(new HostHeaderMiddleware())
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))
            // Parse JSON bodies before routing so route-scoped middleware sees parsed data.
            ->add(new BodyParserMiddleware())
            ->add(new RoutingMiddleware($this));

        return $middlewareQueue;
    }

    /**
     * Register application services.
     *
     * @param \Cake\Core\ContainerInterface $container The container.
     * @return void
     */
    public function services(ContainerInterface $container): void
    {
        $container->add(HealthCheckService::class, function (): HealthCheckService {
            $connection = ConnectionManager::get('default');
            assert($connection instanceof Connection);

            return new HealthCheckService([
                new DatabaseHealthCheck($connection),
            ]);
        });
    }

    /**
     * Events.
     *
     * @param \Cake\Event\EventManagerInterface $eventManager Event manager.
     * @return \Cake\Event\EventManagerInterface
     */
    public function events(EventManagerInterface $eventManager): EventManagerInterface
    {
        return $eventManager;
    }
}
