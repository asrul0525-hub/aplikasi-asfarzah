<?php

namespace App\Http\Requests\Owner;

class UpdateMenuCategoryRequest extends StoreMenuCategoryRequest
{
    protected function categoryId(): ?int
    {
        return $this->route('menuCategory')?->id;
    }
}
