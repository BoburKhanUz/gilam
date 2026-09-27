<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\CustomerAccount\CustomerAddressBook;
use App\Domain\CustomerAccount\CustomerProfiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Customer\StoreAddressRequest;
use App\Http\Requests\Api\V1\Customer\UpdateAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Http\Responses\ApiResponse;
use App\Models\CustomerAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The customer's own address book. {address} is looked up inside the
 * caller's profile, so another customer's address id is a 404 (existence is
 * never revealed); the policy re-checks ownership as a second layer.
 * The book holds at most CustomerAddressBook::MAX_ADDRESSES — not paginated.
 */
class AddressController extends Controller
{
    public function __construct(private readonly CustomerProfiles $profiles, private readonly CustomerAddressBook $book) {}

    public function index(Request $request): JsonResponse
    {
        $addresses = $this->profiles->profileOf($request->user())->addresses()
            ->orderByDesc('is_default')->orderBy('id')->get();

        return ApiResponse::success(['addresses' => CustomerAddressResource::collection($addresses)]);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $address = $this->book->create($request->user(), $this->profiles->profileOf($request->user()), $request->validated());

        return ApiResponse::success(['address' => new CustomerAddressResource($address)], 'Address added.', 201);
    }

    public function show(Request $request, string $address): JsonResponse
    {
        return ApiResponse::success(['address' => new CustomerAddressResource($this->own($request, $address, 'view'))]);
    }

    public function update(UpdateAddressRequest $request, string $address): JsonResponse
    {
        $updated = $this->book->update($request->user(), $this->own($request, $address, 'update'), $request->validated());

        return ApiResponse::success(['address' => new CustomerAddressResource($updated)], 'Address updated.');
    }

    public function destroy(Request $request, string $address): JsonResponse
    {
        $promoted = $this->book->delete($request->user(), $this->own($request, $address, 'delete'));

        return ApiResponse::success(['default_address_id' => $promoted?->id], 'Address deleted.');
    }

    public function makeDefault(Request $request, string $address): JsonResponse
    {
        $default = $this->book->makeDefault($request->user(), $this->own($request, $address, 'update'));

        return ApiResponse::success(['address' => new CustomerAddressResource($default)], 'Default address changed.');
    }

    private function own(Request $request, string $id, string $ability): CustomerAddress
    {
        $address = $this->profiles->profileOf($request->user())->addresses()
            ->whereKey(ctype_digit($id) ? (int) $id : 0)->firstOrFail();

        Gate::authorize($ability, $address);

        return $address;
    }
}
