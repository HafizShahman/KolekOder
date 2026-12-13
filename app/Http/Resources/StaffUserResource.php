<?php

namespace App\Http\Resources;

/** A staff member as shown on an order: just who they are. */
class StaffUserResource extends ModelResource
{
    protected array $fields = ['id', 'name'];
}
