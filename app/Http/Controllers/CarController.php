<?php

namespace App\Http\Controllers;

use App\Models\Car;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CarController extends Controller
{
    // GET /api/cars — Liste toutes les voitures (avec filtres optionnels)
    public function index(Request $request)
    {
        $request->validate([
            'type' => 'nullable|in:all,economy,standard,luxury,suv',
            'status' => 'nullable|in:available,rented,maintenance',
            'max_price' => 'nullable|numeric|min:0',
            'search' => 'nullable|string|max:255',
        ]);
        $query = Car::query();

        // Filtrer par type
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        // Filtrer par statut
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filtrer par prix max
        if ($request->filled('max_price')) {
            $query->where('price_per_day', '<=', $request->max_price);
        }

        // Recherche par marque ou modèle
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('brand', 'like', '%'.$request->search.'%')
                    ->orWhere('model', 'like', '%'.$request->search.'%');
            });
        }

        $cars = $query->orderBy('created_at', 'desc')->get();

        return response()->json($cars);
    }

    // GET /api/cars/{id}
    public function show($id)
    {
        $car = Car::findOrFail($id);

        return response()->json($car);
    }

    // POST /api/cars (admin)
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->vehicleRules());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $car = Car::create($validator->validated());

        return response()->json($car, 201);
    }

    // PUT /api/cars/{id} (admin)
    public function update(Request $request, $id)
    {
        $car = Car::findOrFail($id);
        $validator = Validator::make($request->all(), $this->vehicleRules($car));
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $car->update($validator->validated());

        return response()->json($car);
    }

    // DELETE /api/cars/{id} (admin)
    public function destroy($id)
    {
        $car = Car::findOrFail($id);
        $car->delete();

        return response()->json(['message' => 'Voiture supprimée']);
    }

    private function vehicleRules(?Car $car = null): array
    {
        $required = $car ? 'sometimes|required' : 'required';

        return [
            'brand' => $required.'|string|max:255',
            'model' => $required.'|string|max:255',
            'license_plate' => [$car ? 'sometimes' : 'required', 'required', 'string', 'max:255', Rule::unique('cars', 'license_plate')->ignore($car?->id)],
            'type' => $required.'|in:economy,standard,luxury,suv',
            'price_per_day' => $required.'|numeric|min:0|max:999999.99',
            'seats' => 'sometimes|integer|min:2|max:9',
            'status' => 'sometimes|in:available,rented,maintenance',
            'description' => 'nullable|string',
            'image' => 'nullable|url:http,https|max:255',
        ];
    }
}
