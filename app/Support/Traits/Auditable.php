<?php

namespace App\Support\Traits;

use App\Modules\Identity\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            AuditLogger::log(
                event: 'created',
                module: method_exists($model, 'auditModule') ? $model->auditModule() : null,
                model: $model,
                oldValues: null,
                newValues: $model->getAttributes(),
                description: class_basename($model).' created (#'.$model->getKey().')',
            );
        });

        static::updated(function (Model $model): void {
            $dirty = $model->getChanges();
            unset($dirty['updated_at']);

            if ($dirty === []) {
                return;
            }

            $old = [];
            foreach (array_keys($dirty) as $key) {
                $old[$key] = $model->getOriginal($key);
            }

            AuditLogger::log(
                event: 'updated',
                module: method_exists($model, 'auditModule') ? $model->auditModule() : null,
                model: $model,
                oldValues: $old,
                newValues: $dirty,
                description: class_basename($model).' updated (#'.$model->getKey().')',
            );
        });

        static::deleted(function (Model $model): void {
            AuditLogger::log(
                event: 'deleted',
                module: method_exists($model, 'auditModule') ? $model->auditModule() : null,
                model: $model,
                oldValues: $model->getOriginal(),
                newValues: null,
                description: class_basename($model).' deleted (#'.$model->getKey().')',
            );
        });
    }
}
