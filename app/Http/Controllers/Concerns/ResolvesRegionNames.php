<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Province;
use App\Models\Regency;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The province and city selects send IndoRegion ids; the tables store names.
 */
trait ResolvesRegionNames
{
    protected function resolveRegionNames(array $data, bool $titleCase = false): array
    {
        foreach (['province' => Province::class, 'city' => Regency::class] as $field => $model) {
            if (isset($data[$field]) && is_numeric($data[$field])) {
                $name = $model::find($data[$field])?->name;
                if ($name !== null) {
                    $data[$field] = $titleCase ? Str::title(strtolower($name)) : $name;
                }
            }
        }

        return $data;
    }

    /**
     * What the province and city selects of a form need: every province, and for a saved record its province, the
     * cities of that province and its city (nothing is selected on a new record).
     *
     * @return array{provinces: Collection, selectedProvinceId: ?string, availableCities: Collection, selectedCityId: ?string}
     */
    protected function regionFormData(?string $savedProvince, ?string $savedCity): array
    {
        $provinces = Province::orderBy('name')->get();
        $selectedProvinceId = $this->selectedProvinceId($savedProvince);
        $availableCities = $selectedProvinceId
            ? Regency::where('province_id', $selectedProvinceId)->orderBy('name')->get()
            : collect();

        return [
            'provinces' => $provinces,
            'selectedProvinceId' => $selectedProvinceId,
            'availableCities' => $availableCities,
            'selectedCityId' => $this->selectedCityId($availableCities, $savedCity),
        ];
    }

    /**
     * The id of the saved province, found without regard to case (the tables keep names in capitals or title case).
     */
    protected function selectedProvinceId(?string $savedName): ?string
    {
        return $savedName ? Province::whereRaw('LOWER(name) = ?', [mb_strtolower($savedName)])->value('id') : null;
    }

    /**
     * The id of the saved city in the city list: the list holds IndoRegion names in capitals, a saved record may hold the same name title-cased.
     */
    protected function selectedCityId(Collection $cities, ?string $savedName): ?string
    {
        return $savedName ? $cities->first(fn ($city) => strcasecmp($city->name, $savedName) === 0)?->id : null;
    }
}
