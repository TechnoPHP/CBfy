<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Storefront\Design\StoreThemeService;
use Cake\Http\Response;

/**
 * The store's custom themes: /api/v1/admin/design/themes (Phase 05). design.view / design.manage.
 */
class StoreThemesController extends AuthenticatedApiController
{
    /**
     * GET /design/themes
     *
     * @param \App\Storefront\Design\StoreThemeService $themes Themes.
     * @return \Cake\Http\Response
     */
    public function index(StoreThemeService $themes): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($themes->list());
    }

    /**
     * POST /design/themes {name, base_theme, tokens?}
     *
     * @param \App\Storefront\Design\StoreThemeService $themes Themes.
     * @return \Cake\Http\Response
     */
    public function add(StoreThemeService $themes): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond($themes->create(
            $this->staffActor(),
            $this->input('name'),
            $this->input('base_theme'),
            $this->input('tokens'),
        ), 201);
    }

    /**
     * PATCH /design/themes/{uuid} {name?, tokens?}
     *
     * @param string $uuid Uuid.
     * @param \App\Storefront\Design\StoreThemeService $themes Themes.
     * @return \Cake\Http\Response
     */
    public function edit(string $uuid, StoreThemeService $themes): Response
    {
        $this->request->allowMethod(['patch']);
        $data = array_intersect_key((array)$this->request->getData(), ['name' => true, 'tokens' => true]);

        return $this->respond($themes->update($this->staffActor(), $uuid, $data));
    }

    /**
     * DELETE /design/themes/{uuid}
     *
     * @param string $uuid Uuid.
     * @param \App\Storefront\Design\StoreThemeService $themes Themes.
     * @return \Cake\Http\Response
     */
    public function delete(string $uuid, StoreThemeService $themes): Response
    {
        $this->request->allowMethod(['delete']);
        $themes->delete($this->staffActor(), $uuid);

        return $this->respond(['deleted' => true]);
    }
}
