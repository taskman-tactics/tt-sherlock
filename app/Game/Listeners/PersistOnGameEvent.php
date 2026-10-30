<?php

namespace App\Game\Listeners;

use App\Models\GameEvent;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Laracord\HasLaracord;
use ReflectionObject;
use ReflectionProperty;
use UnitEnum;

class PersistOnGameEvent {
    use HasLaracord;

    /**
     * @param  array<int, mixed>  $payload
     */
    public function handle(string $eventName, array $payload): void {
        $serialized = $this->serializeEvent($payload[0] ?? null);

        GameEvent::query()->create([
            'event' => $eventName,
            'payload' => $serialized,
        ]);

        $this->logger()->debug($eventName, [
            'payload' => $serialized,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEvent(mixed $event): array {
        if (! is_object($event)) {
            return ['value' => $event];
        }

        $visited = [];
        $out = [];

        foreach ((new ReflectionObject($event))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $out[$property->getName()] = $this->serializeValue($property->getValue($event), $visited);
        }

        return $out;
    }

    /**
     * @param  array<int, true>  $visited
     */
    private function serializeValue(mixed $value, array &$visited): mixed {
        if ($value instanceof Model) {
            $id = spl_object_id($value);

            if (isset($visited[$id])) {
                return [
                    '__ref' => $value::class.'#'.$value->getKey(),
                ];
            }

            $visited[$id] = true;

            return $value->toArray();
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if (is_array($value)) {
            $serialized = [];

            foreach ($value as $key => $item) {
                $serialized[$key] = $this->serializeValue($item, $visited);
            }

            return $serialized;
        }

        if (is_object($value)) {
            $id = spl_object_id($value);

            if (isset($visited[$id])) {
                return [
                    '__ref' => $value::class,
                ];
            }

            $visited[$id] = true;
            $out = [];

            foreach ((new ReflectionObject($value))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->isStatic()) {
                    continue;
                }

                $out[$property->getName()] = $this->serializeValue($property->getValue($value), $visited);
            }

            return $out;
        }

        return $value;
    }
}
