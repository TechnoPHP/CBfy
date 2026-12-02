<?php
declare(strict_types=1);

namespace App\Error;

use App\Http\ApiResponse;
use Cake\Core\Configure;
use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\Exception\HttpException;
use Cake\Http\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * Renders /api/* errors as the JSON error envelope; everything else uses Cake's
 * normal HTML error pages.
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
        if ($request === null || !ApiResponse::isApiRequest($request)) {
            return parent::render();
        }

        $this->clearOutput();
        $error = ApiErrorMapper::map($this->error, (bool)Configure::read('debug'));

        $response = new Response();
        if ($this->error instanceof HttpException) {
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
}
