<?php

namespace App\Scopes;

use App\Enums\JobStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class PublicJobScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where('status', JobStatus::Published->value)
            ->where(function (Builder $q) {
                $q->whereNull('application_deadline')
                    ->orWhere('application_deadline', '>=', now());
            });
    }
}
