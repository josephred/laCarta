<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\Empresa;
use App\Models\Mesa;
use App\Models\MenuItem;
use App\Models\ModificadorGrupo;
use App\Models\ModificadorOpcion;
use App\Models\Tenant;
use App\Models\Usuario;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Datos de demo: un restaurante chileno (CLP) con carta, personal y mesas.
 * No usa WithoutModelEvents a propósito: el trait BelongsToTenant necesita el
 * evento `creating` para autocompletar tenant_id.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $empresa = Empresa::create(['nombre' => 'La Parrilla']);
        $tenant = Tenant::create([
            'empresa_id' => $empresa->id,
            'nombre' => 'La Parrilla',
            'slug' => 'laparrilla',
            'moneda' => 'CLP',
            'zona_horaria' => 'America/Santiago',
            'config' => ['iva' => 0.19],
            'estado' => 'activo',
        ]);

        // Fija el tenant en contexto: los modelos con BelongsToTenant autocompletan tenant_id.
        app(TenantContext::class)->set($tenant);

        // Personal (§3)
        Usuario::create(['tenant_id' => null, 'rol' => 'superadmin', 'nombre' => 'Super Admin', 'email' => 'super@lacarta.app', 'password_hash' => Hash::make('secret123'), 'estado' => 'activo']);
        Usuario::create(['tenant_id' => $tenant->id, 'empresa_id' => $empresa->id, 'rol' => 'admin_restaurante', 'nombre' => 'Admin Parrilla', 'email' => 'admin@laparrilla.cl', 'password_hash' => Hash::make('secret123'), 'estado' => 'activo']);
        $juan = Usuario::create(['tenant_id' => $tenant->id, 'rol' => 'staff', 'nombre' => 'Mesero Juan', 'email' => 'juan@laparrilla.cl', 'password_hash' => Hash::make('secret123'), 'estado' => 'activo']);

        // Carta (precios CLP = enteros, sin decimales). Clasificada por secciones (§6).
        $entradas = Categoria::create(['nombre' => 'Entradas', 'orden' => 1, 'activa' => true]);
        $carnes = Categoria::create(['nombre' => 'Carnes', 'orden' => 2, 'activa' => true]);
        $pastas = Categoria::create(['nombre' => 'Pastas', 'orden' => 3, 'activa' => true]);
        $acompanamientos = Categoria::create(['nombre' => 'Acompañamientos', 'orden' => 4, 'activa' => true]);
        $postres = Categoria::create(['nombre' => 'Postres', 'orden' => 5, 'activa' => true]);
        $bebidas = Categoria::create(['nombre' => 'Bebidas', 'orden' => 6, 'activa' => true]);
        $cocteles = Categoria::create(['nombre' => 'Cócteles', 'orden' => 7, 'activa' => true]);

        MenuItem::create([
            'categoria_id' => $entradas->id, 'nombre' => 'Empanada de pino', 'descripcion' => 'Horneada, masa crocante', 'precio' => 2500, 'orden' => 1,
            'descripcion_detallada' => "La clásica empanada chilena de pino: carne de vacuno cortada a cuchillo, cebolla pochada, huevo duro, una aceituna y pasas. Masa hecha en casa y horneada al momento.\n\nSe sirve caliente. Contiene gluten y huevo.",
        ]);
        MenuItem::create(['categoria_id' => $entradas->id, 'nombre' => 'Provoleta', 'descripcion' => 'Queso provolone a la plancha', 'precio' => 5900, 'orden' => 2, 'alergenos' => ['lácteos'],
            'descripcion_detallada' => 'Disco de queso provolone fundido a la plancha con orégano y un toque de ají en escamas. Para compartir, ideal con pan tostado.']);

        $lomo = MenuItem::create([
            'categoria_id' => $carnes->id, 'nombre' => 'Lomo a lo pobre', 'descripcion' => 'Con papas fritas y huevo', 'precio' => 12900, 'orden' => 1,
            'descripcion_detallada' => "Lomo liso de vacuno a la plancha sobre cama de papas fritas, coronado con cebolla caramelizada y dos huevos fritos.\n\nElige el punto de cocción de la carne. Porción abundante.",
        ]);
        $costillar = MenuItem::create(['categoria_id' => $carnes->id, 'nombre' => 'Costillar BBQ', 'descripcion' => 'Cocción lenta 6 horas', 'precio' => 14500, 'orden' => 2,
            'descripcion_detallada' => 'Costillar de cerdo cocido a baja temperatura durante 6 horas y glaseado con salsa BBQ de la casa. Se desprende del hueso. Acompañado de ensalada coleslaw.']);
        MenuItem::create(['categoria_id' => $carnes->id, 'nombre' => 'Bife de chorizo', 'descripcion' => 'Corte argentino 300g', 'precio' => 13500, 'orden' => 3,
            'descripcion_detallada' => 'Jugoso bife de chorizo de 300g a la parrilla, con sal de mar y chimichurri de la casa.']);

        // Imágenes de ejemplo (varias por ítem). SVGs servidos desde /public/demo/menu.
        $lomo->imagenes()->create(['url' => url('/demo/menu/lomo-1.svg'), 'orden' => 1]);
        $lomo->imagenes()->create(['url' => url('/demo/menu/lomo-2.svg'), 'orden' => 2]);
        $costillar->imagenes()->create(['url' => url('/demo/menu/costillar.svg'), 'orden' => 1]);

        // Pastas
        MenuItem::create(['categoria_id' => $pastas->id, 'nombre' => 'Fetuccine Alfredo', 'descripcion' => 'Crema, mantequilla y parmesano', 'precio' => 8900, 'orden' => 1, 'alergenos' => ['gluten', 'lácteos']]);
        MenuItem::create(['categoria_id' => $pastas->id, 'nombre' => 'Ravioles de ricota', 'descripcion' => 'Con salsa pomodoro y albahaca', 'precio' => 9500, 'orden' => 2, 'alergenos' => ['gluten', 'lácteos', 'huevo']]);

        // Acompañamientos
        MenuItem::create(['categoria_id' => $acompanamientos->id, 'nombre' => 'Papas fritas', 'descripcion' => 'Corte rústico', 'precio' => 3500, 'orden' => 1]);
        MenuItem::create(['categoria_id' => $acompanamientos->id, 'nombre' => 'Ensalada a la chilena', 'descripcion' => 'Tomate y cebolla', 'precio' => 3200, 'orden' => 2]);
        MenuItem::create(['categoria_id' => $acompanamientos->id, 'nombre' => 'Puré rústico', 'descripcion' => 'Con mantequilla', 'precio' => 3800, 'orden' => 3, 'alergenos' => ['lácteos']]);

        // Postres
        MenuItem::create(['categoria_id' => $postres->id, 'nombre' => 'Flan casero', 'precio' => 3900, 'orden' => 1, 'alergenos' => ['huevo', 'lácteos']]);
        MenuItem::create(['categoria_id' => $postres->id, 'nombre' => 'Tiramisú', 'descripcion' => 'Café, mascarpone y cacao', 'precio' => 4500, 'orden' => 2, 'alergenos' => ['gluten', 'lácteos', 'huevo']]);

        // Bebidas
        $bebida = MenuItem::create(['categoria_id' => $bebidas->id, 'nombre' => 'Bebida en lata', 'precio' => 2000, 'orden' => 1]);
        MenuItem::create(['categoria_id' => $bebidas->id, 'nombre' => 'Agua mineral', 'descripcion' => 'Con o sin gas', 'precio' => 1800, 'orden' => 2]);
        MenuItem::create(['categoria_id' => $bebidas->id, 'nombre' => 'Jugo natural', 'descripcion' => 'Naranja o frambuesa', 'precio' => 2800, 'orden' => 3]);

        // Cócteles
        MenuItem::create(['categoria_id' => $cocteles->id, 'nombre' => 'Pisco sour', 'descripcion' => 'El clásico chileno', 'precio' => 4900, 'orden' => 1]);
        MenuItem::create(['categoria_id' => $cocteles->id, 'nombre' => 'Mojito', 'descripcion' => 'Ron, menta y lima', 'precio' => 5200, 'orden' => 2]);
        MenuItem::create(['categoria_id' => $cocteles->id, 'nombre' => 'Michelada', 'descripcion' => 'Cerveza, limón y merkén', 'precio' => 4500, 'orden' => 3]);

        // Modificadores (§5.2)
        $punto = ModificadorGrupo::create(['menu_item_id' => $lomo->id, 'nombre' => 'Punto de cocción', 'tipo' => 'unico', 'min' => 1, 'max' => 1, 'obligatorio' => true, 'orden' => 1]);
        foreach (['A punto', 'Jugoso', 'Bien cocido'] as $i => $n) {
            ModificadorOpcion::create(['grupo_id' => $punto->id, 'nombre' => $n, 'precio_extra' => 0, 'orden' => $i]);
        }

        $sabor = ModificadorGrupo::create(['menu_item_id' => $bebida->id, 'nombre' => 'Sabor', 'tipo' => 'unico', 'min' => 1, 'max' => 1, 'obligatorio' => true, 'orden' => 1]);
        foreach (['Cola', 'Cola sin azúcar', 'Naranja', 'Limón'] as $i => $n) {
            ModificadorOpcion::create(['grupo_id' => $sabor->id, 'nombre' => $n, 'precio_extra' => 0, 'orden' => $i]);
        }

        // Mesas con token QR opaco (§8)
        $mesas = [];
        $sectoresMap = [
            1 => 'Salón Principal',
            2 => 'Salón Principal',
            3 => 'Salón Principal',
            4 => 'Terraza',
            5 => 'Terraza',
            6 => 'VIP',
        ];
        for ($i = 1; $i <= 6; $i++) {
            $sector = $sectoresMap[$i] ?? 'Salón Principal';
            $mesas[] = Mesa::create([
                'nombre' => "Mesa {$i}",
                'sector' => $sector,
                // Demo: Mesero Juan atiende el Salón Principal.
                'usuario_id' => $sector === 'Salón Principal' ? $juan->id : null,
                'token_qr' => (string) Str::uuid(),
                'estado' => 'libre',
                'capacidad' => 4,
            ]);
        }

        $this->command->newLine();
        $this->command->info('=== Demo lacarta lista ===');
        $this->command->info('Panel gestor:  /panel   →  admin@laparrilla.cl / secret123  (staff: juan@laparrilla.cl)');
        $this->command->info('Cliente (QR), abrir cualquiera de estas URLs:');
        foreach ($mesas as $m) {
            $this->command->info("  {$m->nombre}:  /m/{$m->token_qr}");
        }
    }
}
