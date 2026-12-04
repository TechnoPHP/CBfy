<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Storefront\Design\StorefrontAssetService;
use Cake\Http\Response;

/**
 * The media library: /api/v1/admin/media (Phase 06, P6-D3). media.view / media.manage.
 * Images live in the store's own S3 (Phase 05 Addendum A).
 */
class MediaController extends AuthenticatedApiController
{
    /**
     * GET /media?search=&kind=&page=&per_page=
     *
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @return \Cake\Http\Response
     */
    public function index(StorefrontAssetService $media): Response
    {
        [$page, $perPage] = $this->paging();
        $search = $this->request->getQuery('search');
        $kind = $this->request->getQuery('kind');
        [$items, $total] = $media->library(
            $page,
            $perPage,
            is_string($search) ? $search : null,
            is_string($kind) ? $kind : null,
        );

        return $this->respondPage($items, $total, $page, $perPage, ['storage_ready' => $media->ready()]);
    }

    /**
     * GET /media/{id}
     *
     * @param string $id Id.
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @return \Cake\Http\Response
     */
    public function view(string $id, StorefrontAssetService $media): Response
    {
        return $this->respond($media->get((int)$id));
    }

    /**
     * POST /media (multipart: file, alt_text?)
     *
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @return \Cake\Http\Response
     */
    public function add(StorefrontAssetService $media): Response
    {
        $uploaded = $media->upload(
            $this->staffActor(),
            'image',
            $this->request->getUploadedFile('file'),
            ['image'],
            $this->input('alt_text'),
        );

        return $this->respond($uploaded, 201);
    }

    /**
     * PATCH /media/{id} {alt_text?, title?}
     *
     * @param string $id Id.
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @return \Cake\Http\Response
     */
    public function edit(string $id, StorefrontAssetService $media): Response
    {
        return $this->respond($media->update($this->staffActor(), (int)$id, (array)$this->request->getData()));
    }

    /**
     * DELETE /media/{id}[?confirm=old_versions]
     *
     * @param string $id Id.
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @return \Cake\Http\Response
     */
    public function delete(string $id, StorefrontAssetService $media): Response
    {
        $media->delete($this->staffActor(), (int)$id, $this->request->getQuery('confirm') === 'old_versions');

        return $this->respond(['deleted' => true]);
    }
}
