<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\Tenant;

class ConfigController extends Controller
{
    public function updateDietaryTags(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tags' => ['present', 'array'],
            'tags.*.id' => ['required', 'string', 'max:50'],
            'tags.*.label' => ['required', 'string', 'max:50'],
            'tags.*.icon' => ['required', 'string', 'max:20'],
        ]);

        $u = $request->user();
        $tenant = Tenant::findOrFail($u->tenant_id);
        
        $config = $tenant->config ?? [];
        $config['dietary_tags'] = $data['tags'];
        
        $tenant->config = $config;
        $tenant->save();

        return response()->json(['config' => $tenant->config]);
    }
}
