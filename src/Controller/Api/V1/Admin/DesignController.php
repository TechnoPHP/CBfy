<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Storefront\Design\DesignService;
use Cake\Http\Response;

/**
 * Storefront design: /api/v1/admin/design (Phase 05). design.view / .manage / .publish.
 */
class DesignController extends AuthenticatedApiController
{
    /**
     * GET /design: layouts, themes, store themes, live version, draft state.
     *
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function index(DesignService $design): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($design->library());
    }

    /**
     * GET /design/draft
     *
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function draft(DesignService $design): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($design->draft());
    }

    /**
     * PUT /design/draft {revision, layout_code?, layout_settings?, theme?, tokens?}
     *
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function saveDraft(DesignService $design): Response
    {
        $this->request->allowMethod(['put']);
        $data = array_intersect_key((array)$this->request->getData(), array_flip([
            'revision',
            'layout_code',
            'layout_settings',
            'theme',
            'tokens',
        ]));

        return $this->respond($design->saveDraft($this->staffActor(), $data));
    }

    /**
     * DELETE /design/draft: reset the draft to the live design.
     *
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function discardDraft(DesignService $design): Response
    {
        $this->request->allowMethod(['delete']);

        return $this->respond($design->discardDraft($this->staffActor()));
    }

    /**
     * POST /design/publish {revision, note?}
     *
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function publish(DesignService $design): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond(
            $design->publish($this->staffActor(), $this->input('revision'), $this->input('note')),
            201,
        );
    }

    /**
     * GET /design/history?page=&per_page=
     *
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function history(DesignService $design): Response
    {
        $this->request->allowMethod(['get']);
        [$page, $perPage] = $this->paging();
        [$items, $total] = $design->history($page, $perPage);

        return $this->respondPage($items, $total, $page, $perPage);
    }

    /**
     * POST /design/history/{version}/rollback {note?}
     *
     * @param string $version Version.
     * @param \App\Storefront\Design\DesignService $design Design.
     * @return \Cake\Http\Response
     */
    public function rollback(string $version, DesignService $design): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond($design->rollback($this->staffActor(), (int)$version, $this->input('note')), 201);
    }
}
