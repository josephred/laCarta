<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\ClienteIdentidad;
use Laravel\Socialite\Contracts\User as SocialUser;

/**
 * Resolución de identidad global de cliente por login social (§7).
 * Un cliente es global (sin tenant): se reutiliza entre restaurantes.
 */
class ClienteSocialService
{
    /**
     * Encuentra el cliente por su identidad social, o lo crea/vincula.
     *
     * Prioridad: (1) identidad existente → mismo cliente; (2) email coincidente →
     * vincular nueva identidad; (3) crear cliente nuevo.
     */
    public function encontrarOCrear(string $proveedor, SocialUser $social): Cliente
    {
        $uid = (string) $social->getId();

        $identidad = ClienteIdentidad::where('proveedor', $proveedor)
            ->where('proveedor_uid', $uid)
            ->first();

        if ($identidad) {
            return $identidad->cliente;
        }

        $email = $social->getEmail();
        $cliente = $email ? Cliente::where('email', $email)->first() : null;

        if (! $cliente) {
            $cliente = Cliente::create([
                'nombre' => $social->getName() ?: ($social->getNickname() ?: 'Cliente'),
                'email' => $email,
                'avatar_url' => $social->getAvatar(),
                'estado' => 'activo',
            ]);
        }

        ClienteIdentidad::create([
            'cliente_id' => $cliente->id,
            'proveedor' => $proveedor,
            'proveedor_uid' => $uid,
            'email_verificado' => $email !== null,
        ]);

        return $cliente;
    }
}
