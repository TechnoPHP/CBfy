<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Settings\AddressService;
use Cake\Http\Response;

/**
 * Business addresses: /api/v1/admin/settings/addresses (Phase 04). settings.view / settings.manage.
 */
class AddressesController extends AuthenticatedApiController
{
    /**
     * @param \App\Settings\AddressService $addresses Addresses.
     * @return \Cake\Http\Response
     */
    public function index(AddressService $addresses): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($addresses->list());
    }

    /**
     * @param \App\Settings\AddressService $addresses Addresses.
     * @return \Cake\Http\Response
     */
    public function add(AddressService $addresses): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond($addresses->create($this->staffActor(), (array)$this->request->getData()), 201);
    }

    /**
     * @param string $id Address id.
     * @param \App\Settings\AddressService $addresses Addresses.
     * @return \Cake\Http\Response
     */
    public function edit(string $id, AddressService $addresses): Response
    {
        $this->request->allowMethod(['patch']);

        return $this->respond($addresses->update($this->staffActor(), (int)$id, (array)$this->request->getData()));
    }

    /**
     * @param string $id Address id.
     * @param \App\Settings\AddressService $addresses Addresses.
     * @return \Cake\Http\Response
     */
    public function delete(string $id, AddressService $addresses): Response
    {
        $this->request->allowMethod(['delete']);
        $addresses->delete($this->staffActor(), (int)$id);

        return $this->respond(['deleted' => (int)$id]);
    }
}
