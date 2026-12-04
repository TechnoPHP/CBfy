<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Storefront\Design\StorefrontAssetService;
use Cake\Http\Response;

/**
 * Logo and favicon images: /api/v1/admin/design/assets (Phase 05). design.view / design.manage.
 */
class StorefrontAssetsController extends AuthenticatedApiController
{
    /**
     * GET /design/assets
     *
     * @param \App\Storefront\Design\StorefrontAssetService $assets Assets.
     * @return \Cake\Http\Response
     */
    public function index(StorefrontAssetService $assets): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($assets->list(), 200, ['storage_ready' => $assets->ready()]);
    }

    /**
     * POST /design/assets (multipart: kind, file)
     *
     * @param \App\Storefront\Design\StorefrontAssetService $assets Assets.
     * @return \Cake\Http\Response
     */
    public function add(StorefrontAssetService $assets): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond(
            $assets->upload($this->staffActor(), $this->input('kind'), $this->request->getUploadedFile('file')),
            201,
        );
    }

    /**
     * DELETE /design/assets/{id}
     *
     * @param string $id Id.
     * @param \App\Storefront\Design\StorefrontAssetService $assets Assets.
     * @return \Cake\Http\Response
     */
    public function delete(string $id, StorefrontAssetService $assets): Response
    {
        $this->request->allowMethod(['delete']);
        $assets->delete($this->staffActor(), (int)$id);

        return $this->respond(['deleted' => true]);
    }
}
