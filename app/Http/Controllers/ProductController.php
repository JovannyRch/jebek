<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $user_id = $request->user()->id;


        if ($request->has('search')) {
            $products = Product::where('user_id', $user_id)->where(function ($query) use ($request) {
                $isPostgreSQL = DB::connection()->getDriverName() === 'pgsql';
                $likeOperator = $isPostgreSQL ? 'ILIKE' : 'LIKE';
                $query->where('name', $likeOperator, '%' . $request->search . '%')
                    ->orWhere('id', $likeOperator, '%' . $request->search . '%');
            })->orderBy('id', 'desc')->paginate(15);

            $products->appends(['search' => $request->search]);
        } else {
            $products = Product::where('user_id', $user_id)->orderBy('id', 'desc')->paginate(15);
        }


        return response()->json($products);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required',
            'price' => 'required',
            'stock' => 'required',
        ]);

        $user_id = $request->user()->id;

        $product = Product::create([
            'name' => $request->name,
            'price' => $request->price,
            'cost' => $request->cost ?? 0,
            'stock' => $request->stock,
            'user_id' => $user_id,
        ]);
        return response()->json($product);
    }

    public function update(Request $request, $id)
    {

        $user_id = $request->user()->id;

        $product = Product::where('user_id', $user_id)->where('id', $id)->first();

        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }


        if ($request->has('name')) {
            $product->name = $request->name;
        }
        if ($request->has('price')) {
            $product->price = $request->price;
        }
        if ($request->has('cost')) {
            $product->cost = $request->cost;
        }
        if ($request->has('stock')) {
            $product->stock = $request->stock;
        }


        $product->save();
        return response()->json($product);
    }

    public function destroy($id)
    {
        $product = Product::findOrFail($id);
        $product->delete();
        return response()->json($product);
    }

    public function show($id)
    {
        $product = Product::findOrFail($id);

        $total_sales = $product->sales()->sum('quantity');

        $product->total_sales = $total_sales;

        return response()->json($product);
    }
}
