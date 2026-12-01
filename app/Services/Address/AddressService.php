<?php

namespace App\Services\Address;

use App\Enums\AddressType;
use App\Exceptions\GeneralException;
use App\Models\Address\CustomerAddress;
use App\Repositories\Address\CustomerAddressRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AddressService
{
    public function __construct(private readonly CustomerAddressRepository $addresses) {}

    /**
     * @return Collection<int, CustomerAddress>
     */
    public function forCustomer(mixed $contactId): Collection
    {
        return $this->addresses->forContact($contactId, ['district:id,name', 'area', 'contact:id,name,phone']);
    }

    /**
     * Addresses with district and area, for checkout.
     *
     * @return Collection<int, CustomerAddress>
     */
    public function shippingAddresses(mixed $contactId): Collection
    {
        return $this->addresses->forContact($contactId, ['district', 'area']);
    }

    /**
     * Create an address; when it's flagged default, the customer's other addresses lose that flag first.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws GeneralException when the customer already has an address of this singular type
     */
    public function create(int $contactId, array $validated): void
    {
        $this->save($contactId, $validated, null, fn (array $attributes) => $this->addresses->create(array_merge($attributes, [
            'contact_id' => $contactId,
        ])));
    }

    /**
     * Update an address; when it's flagged default, the customer's other addresses lose that flag first.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws GeneralException when the customer already has an address of this singular type
     */
    public function update(CustomerAddress $address, int $contactId, array $validated): void
    {
        $this->save($contactId, $validated, $address->id, fn (array $attributes) => $address->update($attributes));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function clearDefaultsFlaggedIn(int $contactId, array $validated, ?int $exceptId = null): void
    {
        foreach (['is_default_shipping', 'is_default_billing'] as $column) {
            if (! empty($validated[$column])) {
                $this->addresses->clearDefault($contactId, $column, $exceptId);
            }
        }
    }

    /**
     * Save the address after clearing the default flags it takes over, in one transaction.
     * Home and Office addresses are always labelled as such; Other addresses keep the customer's name for them.
     * The unique index catches a second Home or Office that slipped past validation in a concurrent request.
     *
     * @param  array<string, mixed>  $validated
     * @param  callable(array<string, mixed>): mixed  $persist
     *
     * @throws GeneralException
     */
    private function save(int $contactId, array $validated, ?int $addressId, callable $persist): void
    {
        $type = AddressType::from($validated['type']);

        $validated['label'] = $type->isSingular() ? $type->defaultLabel() : trim((string) $validated['label']);

        try {
            DB::transaction(function () use ($contactId, $validated, $addressId, $persist) {
                $this->clearDefaultsFlaggedIn($contactId, $validated, $addressId);
                $persist($validated);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new GeneralException("Your {$type->defaultLabel()} address is already saved. Edit that one instead.", 422, $e);
        }
    }

    /**
     * @throws GeneralException when the address isn't the customer's
     */
    public function ensureOwnedBy(CustomerAddress $address, int $contactId): void
    {
        if ((int) $address->contact_id !== $contactId) {
            throw new GeneralException('Address not found', 404);
        }
    }

    /**
     * Make the address the only default for the column (is_default_shipping / is_default_billing).
     */
    public function makeDefault(CustomerAddress $address, int $contactId, string $column): void
    {
        $this->addresses->clearDefault($contactId, $column, $address->id);

        $address->update([$column => true]);
    }

    /**
     * @return array{shippingAddress: ?CustomerAddress, billingAddress: ?CustomerAddress}
     */
    public function defaults(int $contactId): array
    {
        return [
            'shippingAddress' => $this->addresses->findDefault($contactId, 'is_default_shipping'),
            'billingAddress' => $this->addresses->findDefault($contactId, 'is_default_billing'),
        ];
    }
}
