<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Cms\Forms\FormSubmissionService;
use App\Storefront\StorefrontPage;
use Cake\Http\Response;

/**
 * Storefront form submissions (Phase 06, P6-D2): POST /forms/contact and /forms/newsletter.
 *
 * Works without JavaScript: success → 303 back to the page with ?sent=<widget>#<widget>; problems →
 * the page is shown again (422) with the visitor's input and the messages next to the fields.
 */
class FormsController extends StorefrontController
{
    /**
     * POST /forms/contact
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param \App\Cms\Forms\FormSubmissionService $forms Forms.
     * @return \Cake\Http\Response
     */
    public function contact(StorefrontPage $page, FormSubmissionService $forms): Response
    {
        return $this->handle(FormSubmissionService::CONTACT, $page, $forms);
    }

    /**
     * POST /forms/newsletter
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param \App\Cms\Forms\FormSubmissionService $forms Forms.
     * @return \Cake\Http\Response
     */
    public function newsletter(StorefrontPage $page, FormSubmissionService $forms): Response
    {
        return $this->handle(FormSubmissionService::NEWSLETTER, $page, $forms);
    }

    /**
     * @param string $type Form type.
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param \App\Cms\Forms\FormSubmissionService $forms Forms.
     * @return \Cake\Http\Response
     */
    private function handle(string $type, StorefrontPage $page, FormSubmissionService $forms): Response
    {
        $this->request->allowMethod(['post']);
        $result = $forms->submit($type, $this->request);
        if ($result['status'] === 'missing') {
            return $this->renderLive($page, 'not_found', [
                'status' => 404,
                'noindex' => true,
                'title' => 'Page not found',
            ]);
        }
        $widget = (string)($result['widget'] ?? '');
        $path = (string)($result['path'] ?? '/');
        if ($result['status'] === 'sent') {
            $location = $path . '?sent=' . rawurlencode($widget) . '#' . rawurlencode($widget);

            return $this->response = $this->response
                ->withStatus(303)
                ->withHeader('Location', $location)
                ->withHeader('Cache-Control', 'no-store');
        }

        return $this->renderLive($page, 'page', [
            'status' => 422,
            'cache' => 'no-store',
            'formState' => [
                'widget' => $widget,
                'errors' => $result['errors'] ?? [],
                'values' => $result['values'] ?? [],
                'message' => $result['message'] ?? null,
            ],
        ], $result['page'] ?? null);
    }
}
