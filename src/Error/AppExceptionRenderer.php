<?php
declare(strict_types=1);

namespace App\Error;

use App\Http\ApiResponse;
use App\Tenancy\Exception\TenantStateException;
use Cake\Core\Configure;
use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\Exception\HttpException;
use Cake\Http\Response;
use Cake\View\ViewBuilder;
use Psr\Http\Message\ResponseInterface;

/**
 * Renders /api/* errors as the JSON error envelope; tenant state errors (store not found /
 * unavailable / suspended) as dedicated noindex HTML pages; everything else uses Cake's
 * normal HTML error pages. Tenant 503s carry Retry-After.
 */
class AppExceptionRenderer extends WebExceptionRenderer
{
    /**
     * Render.
     *
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function render(): ResponseInterface
    {
        $request = $this->request;
        $isApi = $request !== null && ApiResponse::isApiRequest($request);

        if (!$isApi && $this->error instanceof TenantStateException) {
            return $this->renderTenantStatePage($this->error);
        }
        if (!$isApi) {
            return parent::render();
        }
        assert($request !== null);

        $this->clearOutput();
        $error = ApiErrorMapper::map($this->error, (bool)Configure::read('debug'));

        $response = $this->withRetryAfter(new Response());
        if ($this->error instanceof HttpException || $this->error instanceof ApiException) {
            foreach ($this->error->getHeaders() as $name => $value) {
                $response = $response->withHeader($name, $value);
            }
        }

        $body = ApiResponse::errorBody(
            $error['code'],
            $error['message'],
            ApiResponse::requestId($request),
            $error['details'],
            $error['debug'],
        );

        return ApiResponse::json($response, $body, $error['status']);
    }

    /**
     * @param \App\Tenancy\Exception\TenantStateException $error Error.
     * @return \Cake\Http\Response
     */
    private function renderTenantStatePage(TenantStateException $error): Response
    {
        $this->clearOutput();
        $status = $error->getCode();
        $view = (new ViewBuilder())
            ->setLayout('tenant_state')
            ->setTemplatePath('TenantState')
            ->setTemplate($error->template())
            ->setVars([
                'storeName' => $error->storeName(),
                'status' => $status,
                'requestId' => $this->request !== null ? ApiResponse::requestId($this->request) : null,
            ])
            ->build($this->request);

        return $this->withRetryAfter(new Response())
            ->withStatus($status)
            ->withType('html')
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withStringBody($view->render());
    }

    /**
     * @param \Cake\Http\Response $response Response.
     * @return \Cake\Http\Response
     */
    private function withRetryAfter(Response $response): Response
    {
        if ($this->error instanceof TenantStateException && $this->error->getCode() === 503) {
            return $response->withHeader('Retry-After', (string)(int)Configure::read('Tenancy.retryAfter', 300));
        }

        return $response;
    }
}
