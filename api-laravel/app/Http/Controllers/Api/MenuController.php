<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MenuRequest;
use App\Http\Resources\MenuResource;
use App\Models\Menu;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index(Request $request)
    {
        $query = Menu::query();

        if ($request->filled('kantin_id')) {
            $query->where('kantin_id', (int) $request->query('kantin_id'));
        }

        if ($request->filled('kategori_id')) {
            $query->where('kategori_id', (int) $request->query('kategori_id'));
        }

        if ($request->filled('search')) {
            $keyword = trim((string) $request->query('search'));
            $query->where('nama', 'like', '%' . $keyword . '%');
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return MenuResource::collection($query->orderBy('id')->get());
    }

    public function store(MenuRequest $request)
    {
        $menu = Menu::create($request->validated());
        $menu->refresh();

        return (new MenuResource($menu))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Menu $menu)
    {
        return new MenuResource($menu);
    }

    public function update(MenuRequest $request, Menu $menu)
    {
        $menu->update($request->validated());

        return new MenuResource($menu->refresh());
    }

    public function destroy(Menu $menu)
    {
        $menu->delete();

        return response()->noContent();
    }
}
