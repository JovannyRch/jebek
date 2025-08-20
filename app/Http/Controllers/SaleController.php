<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{

    public function index(Request $request)
    {
        $user_id = $request->user()->id;

        //search query
        if ($request->has('search')) {
            $sales = Sale::where('user_id', $user_id)->where(function ($query) use ($request) {
                $isPostgreSQL = DB::connection()->getDriverName() === 'pgsql';
                $likeOperator = $isPostgreSQL ? 'ILIKE' : 'LIKE';
                $query->where('folio', $likeOperator, '%' . $request->search . '%');
            })->with('product')->orderBy('date', 'desc')->orderBy('id', 'desc')->paginate(15);

            $sales->appends(['search' => $request->search]);
        } else {
            $sales = Sale::where('user_id', $user_id)->with('product')->orderBy('date', 'desc')->orderBy('id', 'desc')->paginate(15);
        }


        return response()->json($sales);
    }



    public function store(Request $request)
    {
        $user_id = $request->user()->id;

        $request->validate([
            'product_id' => 'required',
            'quantity' => 'required',
            'date' => 'date',
        ]);

        $product = Product::where('id', $request->product_id)->where('user_id', $user_id)->first();

        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        if ($product->stock < $request->quantity) {
            return response()->json(['message' => 'Not enough stock'], 400);
        }
        $product->stock -= $request->quantity;
        $product->save();



        $profit = ($product->price - $product->cost) * $request->quantity;
        #$profit = $profit - ($profit * 0.16);

        $sale = Sale::create([
            'product_id' => $product->id,
            'unit_price' => $product->price,
            'quantity' => $request->quantity,
            'total_price' => $product->price * $request->quantity,
            'date' => $request->date ?? now(),
            'profit' => $profit,
            'folio' => Sale::generateFolio(),
            'user_id' => $user_id,
        ]);

        return response()->json($sale);
    }


    public function destroy(Request $request, $id)
    {
        $user_id = $request->user()->id;

        $sale = Sale::where('user_id', $user_id)->where('id', $id)->first();

        if (!$sale) {
            return response()->json(['message' => 'Sale not found'], 404);
        }

        $product = Product::where('id', $sale->product_id)->where('user_id', $user_id)->first();

        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        $product->stock += $sale->quantity;
        $product->save();

        $sale->delete();

        return response()->json(['message' => 'Sale deleted']);
    }


    public function statics(Request $request)
    {
        $user_id = $request->user()->id;

        $startDate = null;
        $endDate = null;
        $period = $request->input('period', 'all_time');

        if ($period === 'currentMonth') {
            $startDate = Carbon::now()->startOfMonth();
            $endDate   = Carbon::now()->endOfMonth();
        } elseif ($period === 'previousMonth') {
            $startDate = Carbon::now()->subMonth()->startOfMonth();
            $endDate   = Carbon::now()->subMonth()->endOfMonth();
        } elseif ($period === 'last7Days') {
            $startDate = Carbon::now()->subDays(7);
            $endDate   = Carbon::now();
        } elseif ($period === 'last30Days') {
            $startDate = Carbon::now()->subDays(30);
            $endDate   = Carbon::now();
        } elseif ($period === 'thisWeek') {
            $startDate = Carbon::now()->startOfWeek();
            $endDate   = Carbon::now();
        } elseif ($period === 'lastWeek') {
            $startDate = Carbon::now()->subWeek()->startOfWeek();
            $endDate   = Carbon::now()->subWeek()->endOfWeek();
        } elseif ($period === 'thisQuarter') {
            $startDate = Carbon::now()->startOfQuarter();
            $endDate   = Carbon::now()->endOfQuarter();
        } elseif ($period === 'lastQuarter') {
            $startDate = Carbon::now()->subQuarter()->startOfQuarter();
            $endDate   = Carbon::now()->subQuarter()->endOfQuarter();
        } elseif ($period === 'thisYear') {
            $startDate = Carbon::now()->startOfYear();
            $endDate   = Carbon::now();
        } elseif ($period === 'lastYear') {
            $startDate = Carbon::now()->subYear()->startOfYear();
            $endDate   = Carbon::now()->subYear()->endOfYear();
        } elseif ($period === 'allTime') {
            // No se establece un rango de fechas específico
        } elseif ($period === 'custom') {
            if ($request->has('start_date') && $request->has('end_date')) {
                $startDate = Carbon::parse($request->input('start_date'));
                $endDate   = Carbon::parse($request->input('end_date'));
            }
        }

        // Consulta para obtener las ventas filtradas por usuario y, si se especifica, por fecha
        $salesQuery = Sale::where('user_id', $user_id)
            ->with('product');

        if ($startDate && $endDate) {
            $salesQuery->whereBetween('date', [$startDate, $endDate]);
        }

        $sales = $salesQuery
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        // Calcular totales
        $totalSales  = 0;
        $totalProfit = 0;
        foreach ($sales as $sale) {
            $totalSales  += $sale->total_price;
            $totalProfit += $sale->profit;
        }
        $salesCount  = count($sales);
        $averageSale = $salesCount > 0 ? $totalSales / $salesCount : 0;

        // Consulta para obtener los productos más vendidos (top 5)
        $bestSellingProducts = Sale::selectRaw('product_id, SUM(quantity) as total_quantity')
            ->where('user_id', $user_id)
            ->when($startDate && $endDate, function ($query) use ($startDate, $endDate) {
                return $query->whereBetween('date', [$startDate, $endDate]);
            })
            ->groupBy('product_id')
            ->orderByDesc('total_quantity')
            ->with('product')
            ->limit(5)
            ->get();

        return response()->json([
            'total_sales'          => doubleval($totalSales),
            'total_profit'         => doubleval($totalProfit),
            'sales_count'          => $salesCount,
            'average_sale'         => doubleval($averageSale),
            'top_selling_products' => $bestSellingProducts,
            'chart_data'           => $this->salesChartData($sales),
            'profit_chart'         => $this->profitChart($sales),
        ]);
    }

    private function salesChartData($sales)
    {
        $groupedByDay = [];
        foreach ($sales as $sale) {
            $day = Carbon::parse($sale->date)->format('Y-m-d');
            if (!isset($groupedByDay[$day])) {
                $groupedByDay[$day] = 0;
            }
            $groupedByDay[$day] += $sale->total_price;
        }
        ksort($groupedByDay);
        $chartData = [];
        foreach ($groupedByDay as $day => $total) {
            $chartData[] = [
                'date' => $day,
                'total_sales' => doubleval($total),
            ];
        }
        return $chartData;
    }

    private function profitChart($sales)
    {
        $groupedByDay = [];
        foreach ($sales as $sale) {
            $day = Carbon::parse($sale->date)->format('Y-m-d');
            if (!isset($groupedByDay[$day])) {
                $groupedByDay[$day] = 0;
            }
            $groupedByDay[$day] += $sale->profit;
        }
        ksort($groupedByDay);
        $chartData = [];
        foreach ($groupedByDay as $day => $total) {
            $chartData[] = [
                'date' => $day,
                'total_sales' => doubleval($total),
            ];
        }
        return $chartData;
    }

    //show
    public function show(Request $request, $id)
    {
        $user_id = $request->user()->id;

        $sale = Sale::where('user_id', $user_id)->where('id', $id)->with('product')->first();

        if (!$sale) {
            return response()->json(['message' => 'Sale not found'], 404);
        }

        return response()->json($sale);
    }

    public function salesByProduct(Request $request, $id)
    {
        $user_id = $request->user()->id;

        $sales = Sale::where('user_id', $user_id)->where('product_id', $id)->with('product')->orderBy('date', 'desc')->orderBy('id', 'desc')->paginate(15);

        return response()->json($sales);
    }
}
