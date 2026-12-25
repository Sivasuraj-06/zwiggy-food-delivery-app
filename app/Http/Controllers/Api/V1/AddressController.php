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
        $addresses = $request->user()->addresses()->orderByDesc('is_default')->orderBy('id')->get();

        // Addresses saved before maps existed get their point the first time they are listed (a few at a time).
        $geocoder = app(\App\Services\Geocoder::class);
        foreach ($addresses->filter(fn ($a) => $a->latitude === null)->take(3) as $address) {
            $geocoder->fillAddress($address);
        }

        return AddressResource::collection($addresses);
    }

    public function store(StoreAddressRequest $request)
    {
        $user = $request->user();
        $data = $this->withPoint($request->validated());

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
        $data = $this->withPoint($request->validated());

        DB::transaction(function () use ($request, $address, $data) {
            if (! empty($data['is_default'])) {
                $request->user()->addresses()->update(['is_default' => false]);
            }
            $address->update($data);
        });

        return new AddressResource($address->refresh());
    }

    public function makeDefault(Request $request, Address $address): AddressResource
    {
        $this->ownedBy($request, $address);

        DB::transaction(function () use ($request, $address) {
            $request->user()->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return new AddressResource($address->refresh());
    }

    public function destroy(Request $request, Address $address): Response
    {
        $this->ownedBy($request, $address);
        $wasDefault = $address->is_default;
        $address->delete();

        // Never leave a customer with addresses but no default.
        if ($wasDefault) {
            $request->user()->addresses()->orderBy('id')->first()?->update(['is_default' => true]);
        }

        return response()->noContent();
    }

    private function ownedBy(Request $request, Address $address): void
    {
        if ($address->user_id !== $request->user()->id) {
            throw ApiException::notFound('NOT_FOUND', 'Address not found.');   // 404, not 403: don't reveal existence
        }
    }

    /** A pin the customer dropped wins; otherwise place the address on the map from its text. */
    private function withPoint(array $data): array
    {
        if (isset($data['latitude'], $data['longitude'])) {
            return $data;
        }

        $point = app(\App\Services\Geocoder::class)->locate([
            $data['line1'] ?? null, $data['line2'] ?? null, $data['city'] ?? null, $data['pincode'] ?? null,
        ]);
        if ($point) {
            [$data['latitude'], $data['longitude']] = $point;
        }

        return $data;
    }
}
