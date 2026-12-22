<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Services\CartaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartaController extends Controller
{
    public function __construct(protected CartaService $carta) {}

    public function index(Request $request): JsonResponse
    {
        $lang = $request->query('lang');
        return response()->json(['carta' => $this->carta->arbol($lang)]);
    }
}
