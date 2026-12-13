<?php

namespace App\Http\Resources;

class UserResource extends ModelResource
{
    protected array $fields = ['id', 'name', 'email', 'role', 'email_verified_at', 'created_at', 'updated_at'];

    protected array $relations = ['shop' => ShopResource::class];
}
