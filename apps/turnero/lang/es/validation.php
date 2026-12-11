<?php

/*
 * Mensajes de validación en español (APP_LOCALE=es). Solo las reglas que usa el turnero;
 * cualquier otra cae al inglés de Laravel (APP_FALLBACK_LOCALE).
 */
return [
    'accepted' => 'Debe aceptar :attribute.',
    'alpha_dash' => ':Attribute solo admite letras, números, guiones y guiones bajos.',
    'array' => ':Attribute debe ser una lista.',
    'between' => [
        'numeric' => ':Attribute debe estar entre :min y :max.',
        'string' => ':Attribute debe tener entre :min y :max caracteres.',
    ],
    'boolean' => ':Attribute debe ser sí o no.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'date' => ':Attribute no es una fecha válida.',
    'email' => 'Escriba un correo válido.',
    'enum' => 'Elija un valor válido para :attribute.',
    'exists' => 'El :attribute elegido no existe.',
    'file' => ':Attribute debe ser un archivo.',
    'image' => ':Attribute debe ser una imagen.',
    'in' => 'Elija un valor válido para :attribute.',
    'integer' => ':Attribute debe ser un número entero.',
    'max' => [
        'file' => ':Attribute no puede pesar más de :max KB.',
        'numeric' => ':Attribute no puede ser mayor que :max.',
        'string' => ':Attribute no puede tener más de :max caracteres.',
    ],
    'mimes' => ':Attribute debe ser de tipo: :values.',
    'min' => [
        'numeric' => ':Attribute debe ser al menos :min.',
        'string' => ':Attribute debe tener al menos :min caracteres.',
    ],
    'numeric' => ':Attribute debe ser un número.',
    'password' => [
        'letters' => ':Attribute debe tener al menos una letra.',
        'mixed' => ':Attribute debe tener mayúsculas y minúsculas.',
        'numbers' => ':Attribute debe tener al menos un número.',
        'symbols' => ':Attribute debe tener al menos un símbolo.',
        'uncompromised' => ':Attribute aparece en filtraciones conocidas. Elija otra.',
    ],
    'regex' => 'El formato de :attribute no es válido.',
    'required' => 'Escriba :attribute.',
    'required_if' => 'Escriba :attribute.',
    'string' => ':Attribute debe ser texto.',
    'unique' => 'Ya existe otro registro con ese :attribute.',

    'attributes' => [
        'nombre' => 'nombre',
        'descripcion' => 'descripción',
        'codigo' => 'código',
        'estado' => 'estado',
        'nivel' => 'nivel',
        'orden' => 'orden',
    ],
];
