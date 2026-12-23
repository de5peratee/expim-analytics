<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['required', 'numeric', 'gt:0', 'max:10000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            '_form' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return [
            'day' => 'дата',
            'product_id' => 'товар',
            'qty' => 'количество',
            'unit_cost' => 'цена закупки',
            'from' => 'начало периода',
            'until' => 'конец периода',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Заполните поле «:attribute».',
            'integer' => 'Поле «:attribute» должно быть целым числом.',
            'min' => 'Поле «:attribute» не может быть меньше :min.',
            'max' => 'Поле «:attribute» не может быть больше :max.',
            'numeric' => 'Поле «:attribute» должно быть числом.',
            'gt' => 'Поле «:attribute» должно быть больше нуля.',
            'regex' => 'Поле «:attribute»: сумма в рублях, не более двух знаков после точки.',
            'exists' => 'Выберите товар из списка.',
            'date_format' => 'Поле «:attribute»: дата в формате ГГГГ-ММ-ДД.',
            'after_or_equal' => 'Дата слишком ранняя.',
            'before_or_equal' => 'Дата слишком поздняя.',
        ];
    }
}
