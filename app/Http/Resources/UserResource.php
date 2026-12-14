<?php

namespace App\Http\Resources;

use App\Domain\Audit\Audit;
use Illuminate\Http\Request;

class UserResource extends ModelResource
{
    protected array $fields = ['id', 'name', 'email', 'role', 'email_verified_at', 'created_at', 'updated_at'];

    protected array $relations = ['shop' => ShopResource::class];

    /** Shop users also get their role and permissions so the app can show the right screens. */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        if ($this->resource->role === 'shop' && ($membership = $this->resource->membership)) {
            $data['shop_role'] = $membership->role->value;
            $data['shop_permissions'] = $membership->isActive()
                ? array_map(fn ($p) => $p->value, $membership->role->permissions())
                : [];
        }

        // "View as shop": the app shows a banner with the admin's name.
        if ($admin = app(Audit::class)->impersonator()) {
            $data['impersonator'] = ['id' => $admin->id, 'name' => $admin->name];
        }

        // Customers: account details for the Account screen.
        if ($this->resource->role === 'customer') {
            $data['phone'] = $this->resource->phone;
            $data['birthday'] = $this->resource->birthday?->format('Y-m-d');
            $data['notifications'] = $this->resource->notificationPrefs();
        }

        return $data;
    }
}
