<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Cms\Menu\MenuService;
use App\Controller\Api\V1\AuthenticatedApiController;
use Cake\Http\Response;

/**
 * Storefront menus: /api/v1/admin/menus (Phase 06, CR-03). pages.view / pages.manage.
 */
class MenusController extends AuthenticatedApiController
{
    /**
     * GET /menus: both menus, the automatic sources and the pages a link can point to.
     *
     * @param \App\Cms\Menu\MenuService $menus Menus.
     * @return \Cake\Http\Response
     */
    public function index(MenuService $menus): Response
    {
        return $this->respond($menus->all());
    }

    /**
     * PUT /menus/{location} {items: [...]}: replace the whole tree.
     *
     * @param string $location header|footer
     * @param \App\Cms\Menu\MenuService $menus Menus.
     * @return \Cake\Http\Response
     */
    public function edit(string $location, MenuService $menus): Response
    {
        return $this->respond($menus->save($this->staffActor(), $location, $this->input('items')));
    }

    /**
     * DELETE /menus/{location}: back to the automatic navigation.
     *
     * @param string $location header|footer
     * @param \App\Cms\Menu\MenuService $menus Menus.
     * @return \Cake\Http\Response
     */
    public function delete(string $location, MenuService $menus): Response
    {
        return $this->respond($menus->reset($this->staffActor(), $location));
    }
}
