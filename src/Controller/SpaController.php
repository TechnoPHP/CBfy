<?php
declare(strict_types=1);

namespace App\Controller;

use App\Tenancy\TenantContextHolder;
use Cake\Controller\Controller;
use Cake\Event\EventInterface;

/**
 * Serves the HTML shell for the React store-administration app.
 *
 * The shell itself is public (it renders no data); the SPA signs in through
 * /api/v1/admin/auth and every API call is authenticated and authorized server-side
 * (Phase 03). The page carries the CSRF token in a meta tag.
 */
class SpaController extends Controller
{
    /**
     * Use the SPA layout and the Vite helper.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $this->viewBuilder()->setLayout('spa')->addHelper('Vite');
    }

    /**
     * /admin and /admin/* (client-side routes).
     *
     * @return void
     */
    public function admin(): void
    {
        $this->request->allowMethod(['get', 'head']);
        // Store admin exists only on a store host (404 on the platform host).
        $tenant = TenantContextHolder::require();
        $this->response = $this->response
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Cache-Control', 'no-store');
        $this->set('title', ($tenant->displayName ?? 'Store') . ' admin');
        // Phase 03: the SPA sends this as X-CSRF-Token on unsafe API calls (the csrfToken
        // cookie itself stays HttpOnly).
        $csrf = $this->request->getAttribute('csrfToken');
        $this->set('csrfToken', is_string($csrf) ? $csrf : '');
    }
}
