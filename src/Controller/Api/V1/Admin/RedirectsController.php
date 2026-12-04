<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Cms\RedirectService;
use App\Controller\Api\V1\AuthenticatedApiController;
use Cake\Http\Response;

/**
 * Storefront redirects: /api/v1/admin/redirects (Phase 06, P6-D8). pages.view / pages.manage.
 */
class RedirectsController extends AuthenticatedApiController
{
    /**
     * GET /redirects?search=
     *
     * @param \App\Cms\RedirectService $redirects Redirects.
     * @return \Cake\Http\Response
     */
    public function index(RedirectService $redirects): Response
    {
        [$page, $perPage] = $this->paging();
        $search = $this->request->getQuery('search');
        [$items, $total] = $redirects->list($page, $perPage, is_string($search) ? $search : null);

        return $this->respondPage($items, $total, $page, $perPage);
    }

    /**
     * POST /redirects {from_path, to_path, status_code}
     *
     * @param \App\Cms\RedirectService $redirects Redirects.
     * @return \Cake\Http\Response
     */
    public function add(RedirectService $redirects): Response
    {
        return $this->respond($redirects->create($this->staffActor(), (array)$this->request->getData()), 201);
    }

    /**
     * PATCH /redirects/{id}
     *
     * @param string $id Id.
     * @param \App\Cms\RedirectService $redirects Redirects.
     * @return \Cake\Http\Response
     */
    public function edit(string $id, RedirectService $redirects): Response
    {
        return $this->respond($redirects->update($this->staffActor(), (int)$id, (array)$this->request->getData()));
    }

    /**
     * DELETE /redirects/{id}
     *
     * @param string $id Id.
     * @param \App\Cms\RedirectService $redirects Redirects.
     * @return \Cake\Http\Response
     */
    public function delete(string $id, RedirectService $redirects): Response
    {
        $redirects->delete($this->staffActor(), (int)$id);

        return $this->respond(['deleted' => true]);
    }
}
