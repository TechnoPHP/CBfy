<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Auth\Permission;
use App\Cms\PageService;
use App\Controller\Api\V1\AuthenticatedApiController;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Http\Response;

/**
 * CMS pages: /api/v1/admin/pages (Phase 06). pages.view / pages.manage / pages.publish per route.
 */
class PagesController extends AuthenticatedApiController
{
    /**
     * GET /pages?state=&search=&page=&per_page=
     *
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function index(PageService $pages): Response
    {
        [$page, $perPage] = $this->paging();
        $state = $this->request->getQuery('state');
        $search = $this->request->getQuery('search');
        [$items, $total] = $pages->list(
            $page,
            $perPage,
            is_string($state) ? $state : null,
            is_string($search) ? $search : null,
        );

        return $this->respondPage($items, $total, $page, $perPage);
    }

    /**
     * POST /pages {title, slug?, template?}
     *
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function add(PageService $pages): Response
    {
        return $this->respond($pages->create($this->staffActor(), (array)$this->request->getData()), 201);
    }

    /**
     * GET /pages/home: created and seeded on first use when the admin may edit pages.
     *
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function home(PageService $pages): Response
    {
        $actor = $this->staffActor();
        $canEdit = in_array(Permission::PAGES_MANAGE, $actor->permissions, true);
        $home = $pages->home($canEdit ? $actor : null);
        if ($home === null) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'The home page has not been created yet.', 404);
        }

        return $this->respond($home);
    }

    /**
     * GET /pages/{uuid}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function view(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->get($uuid));
    }

    /**
     * PUT /pages/{uuid} {revision, title?, slug?, template?, seo_title?, seo_description?, noindex?, featured_media_id?, content?}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function edit(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->save($this->staffActor(), $uuid, (array)$this->request->getData()));
    }

    /**
     * DELETE /pages/{uuid}/draft: discard changes.
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function discard(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->discard($this->staffActor(), $uuid));
    }

    /**
     * POST /pages/{uuid}/duplicate
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function duplicate(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->duplicate($this->staffActor(), $uuid), 201);
    }

    /**
     * POST /pages/{uuid}/publish {revision, go_live_at?, note?}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function publish(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->publish(
            $this->staffActor(),
            $uuid,
            $this->input('revision'),
            $this->input('go_live_at'),
            $this->input('note'),
        ), 201);
    }

    /**
     * POST /pages/{uuid}/unpublish
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function unpublish(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->unpublish($this->staffActor(), $uuid));
    }

    /**
     * POST /pages/{uuid}/archive {action: gone|redirect, to?}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function archive(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->archive($this->staffActor(), $uuid, $this->input('action'), $this->input('to')));
    }

    /**
     * POST /pages/{uuid}/restore
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function restore(string $uuid, PageService $pages): Response
    {
        return $this->respond($pages->restore($this->staffActor(), $uuid));
    }

    /**
     * GET /pages/{uuid}/versions
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function versions(string $uuid, PageService $pages): Response
    {
        [$page, $perPage] = $this->paging();
        [$items, $total] = $pages->versions($uuid, $page, $perPage);

        return $this->respondPage($items, $total, $page, $perPage);
    }

    /**
     * POST /pages/{uuid}/versions/{version}/load
     *
     * @param string $uuid Uuid.
     * @param string $version Version.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function loadVersion(string $uuid, string $version, PageService $pages): Response
    {
        return $this->respond($pages->loadVersion($this->staffActor(), $uuid, (int)$version));
    }

    /**
     * POST /pages/{uuid}/versions/{version}/rollback {note?}
     *
     * @param string $uuid Uuid.
     * @param string $version Version.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function rollback(string $uuid, string $version, PageService $pages): Response
    {
        return $this->respond($pages->rollback($this->staffActor(), $uuid, (int)$version, $this->input('note')), 201);
    }

    /**
     * POST /pages/{uuid}/versions/{version}/cancel: cancel a scheduled version.
     *
     * @param string $uuid Uuid.
     * @param string $version Version.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function cancelSchedule(string $uuid, string $version, PageService $pages): Response
    {
        return $this->respond($pages->cancelSchedule($this->staffActor(), $uuid, (int)$version));
    }
}
