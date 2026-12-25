<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        return AddressResource::collection($request->user()->addresses()->orderByDesc('is_default')->orderBy('id')->get());
    }

    public function store(StoreAddressRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        $address = DB::transaction(function () use ($user, $data) {
            if (! $user->addresses()->exists()) {
                $data['is_default'] = true;      // first address is the default
            }
            if (! empty($data['is_default'])) {
                $user->addresses()->update(['is_default' => false]);
            }

            return $user->addresses()->create($data);
        });

        return (new AddressResource($address))->response()->setStatusCode(201);
    }

    public function update(StoreAddressRequest $request, Address $address)
    {
        $this->ownedBy($request, $address);
        $data = $request->validated();

        DB::transaction(function () use ($request, $address, $data) {
            if (! empty($data['is_default'])) {
                $request->user()->addresses()->update(['is_default' => false]);
            }
            $address->update($data);
        });

        return new AddressResource($address->refresh());
    }

    public function destroy(Request $request, Address $address): Response
    {
        $this->ownedBy($request, $address);
        $address->delete();

        return response()->noContent();
    }

    private function ownedBy(Request $request, Address $address): void
    {
        if ($address->user_id !== $request->user()->id) {
            throw ApiException::notFound('NOT_FOUND', 'Address not found.');   // 404, not 403: don't reveal existence
        }
    }
}
