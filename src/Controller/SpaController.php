<?php
declare(strict_types=1);

namespace App\Controller;

use App\Tenancy\TenantContextHolder;
use Cake\Controller\Controller;
use Cake\Event\EventInterface;

/**
 * Serves the HTML shell for the React store-administration app.
 *
 * Phase 01: unauthenticated (no data is rendered server-side; the page only
 * calls the public health API). Phase 03 adds authentication in beforeFilter.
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
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->set('title', ($tenant->displayName ?? 'Store') . ' admin');
    }
}
