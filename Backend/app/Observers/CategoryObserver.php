<?php

namespace App\Observers;

use App\Models\Category;
use App\Support\Realtime;

/**
 * Topics appear in every visitor's sidebar and in the admin dashboard, so any change is pushed live to both.
 */
class CategoryObserver
{
    public function created(Category $category): void
    {
        $this->broadcast($category);
    }

    public function updated(Category $category): void
    {
        $this->broadcast($category);
    }

    public function deleted(Category $category): void
    {
        $this->broadcast($category);
    }

    protected function broadcast(Category $category): void
    {
        Realtime::feed('categories.changed', ['category_id' => $category->id]);
        Realtime::moderation('categories.changed', ['category_id' => $category->id]);
    }
}
