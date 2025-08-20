<?php

namespace App\Http\Controllers;

use App\Exports\ExpensesExport;
use App\Exports\ProductsExport;
use App\Exports\SalesExport;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;


class ReportController extends Controller
{

    public function index(Request $request)
    {
        $userId    = $request->user()->id;
        $filter    = $request->input('filter', 'week'); // day, week, month, year
        $today     = Carbon::now();

        // 1. Determinar rango actual y rango anterior
        switch ($filter) {
            case 'day':
                $start      = $today->copy()->startOfDay();
                $end        = $today->copy()->endOfDay();
                $startPrev  = $start->copy()->subDay();
                $endPrev    = $end->copy()->subDay();
                $labelType  = 'day'; // etiqueta por día
                break;
            case 'week':
                $start      = $today->copy()->startOfWeek();
                $end        = $today->copy()->endOfWeek();
                $startPrev  = $start->copy()->subWeek();
                $endPrev    = $end->copy()->subWeek();
                $labelType  = 'day'; // etiqueta por día de la semana
                break;
            case 'month':
                $start      = $today->copy()->startOfMonth();
                $end        = $today->copy()->endOfMonth();
                $startPrev  = $start->copy()->subMonth();
                $endPrev    = $end->copy()->subMonth();
                $labelType  = 'month'; // etiqueta por nombre de mes
                break;
            case 'year':
                $start      = $today->copy()->startOfYear();
                $end        = $today->copy()->endOfYear();
                $startPrev  = $start->copy()->subYear();
                $endPrev    = $end->copy()->subYear();
                $labelType  = 'month'; // etiqueta por mes
                break;
            default:
                // por defecto, como week
                $start      = $today->copy()->startOfWeek();
                $end        = $today->copy()->endOfWeek();
                $startPrev  = $start->copy()->subWeek();
                $endPrev    = $end->copy()->subWeek();
                $labelType  = 'day';
        }


        $salesCurrent =  Sale::where('user_id', $userId)->whereBetween('date', [$start, $end])->get();
        $salesPrev    = Sale::where('user_id', $userId)->whereBetween('date', [$startPrev, $endPrev])->get();

        $salesTotal   = $salesCurrent->sum('total_price');
        $expenses     = Expense::where('user_id', $userId)
            ->whereBetween('date', [$start, $end])
            ->sum('amount');
        $profitTotal  = $salesCurrent->sum('profit');

        $sales_count = Sale::where('user_id', $userId)->count();

        $products_count = Product::where('user_id', $userId)->count();

        $expenses_count = Expense::where('user_id', $userId)

            ->count();

        return response()->json([
            'sales'               => (float) $salesTotal,
            'sales_count'         => (int) $sales_count,
            'expenses'            => (float) $expenses,
            'expenses_count'      => (int) $expenses_count,
            'products_count'      => (int) $products_count,
            'profit'              => (float) $profitTotal,
            'last_transactions'   => $this->getLastTransactions($userId),
            'sales_chart'         => $this->buildChart($salesCurrent, $start, $end, $labelType, 'total_price'),
            'sales_chart_shadow'  => $this->buildChart($salesPrev,    $startPrev, $endPrev, $labelType, 'total_price'),
            'profit_chart'        => $this->buildChart($salesCurrent, $start, $end, $labelType, 'profit'),
            'profit_chart_shadow' => $this->buildChart($salesPrev,    $startPrev, $endPrev, $labelType, 'profit'),
        ]);
    }

    private function buildChart($sales, Carbon $start, Carbon $end, string $labelType, string $field)
    {
        // 1) Inicializar todos los días/meses en 0
        $period = $labelType === 'day'
            ? CarbonPeriod::create($start->startOfDay(), '1 day', $end->startOfDay())
            : CarbonPeriod::create($start->startOfMonth(), '1 month', $end->startOfMonth());

        $totals = [];
        foreach ($period as $dt) {
            $key = $dt->format($labelType === 'day' ? 'Y-m-d' : 'Y-m');
            $totals[$key] = 0;
        }

        // 2) Sumar valores reales
        foreach ($sales as $sale) {
            $dt  = Carbon::parse($sale->date);
            $key = $dt->format($labelType === 'day' ? 'Y-m-d' : 'Y-m');
            if (isset($totals[$key])) {
                $totals[$key] += $sale->{$field} ?? 0;
            }
        }

        // 3) Transformar a array con etiqueta amigable
        $chart = [];
        foreach ($totals as $key => $value) {
            if ($labelType === 'day') {
                // Nombre del día en español, p.ej. "Lunes"
                $label = Carbon::parse($key)
                    ->locale('es')
                    ->isoFormat('dddd');
            } else {
                // Nombre del mes en español, p.ej. "Marzo"
                $label = Carbon::parse($key . '-01')
                    ->locale('es')
                    ->isoFormat('MMMM');
            }
            $chart[] = [
                'label'        => ucfirst($label),
                $field === 'total_price' ? 'total_sales' : 'total_profit' => (float) $value,
            ];
        }

        return $chart;
    }


    public function getLastTransactions($userId = null)
    {
        // Obtener últimas 5 ventas y compras
        $sales = Sale::query()
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get()
            ->map(function ($sale) {
                return [
                    'id' => $sale->id,
                    'type' => 'sale',
                    'description' => 'Venta: ' . $sale->product->name,
                    'amount' => $sale->total_price,
                    'date' => $sale->created_at->format('Y-m-d H:i:s'),
                    'icon' => 'shopping_cart',
                    'entity' => $sale
                ];
            });

        $expenses = Expense::query()
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get()
            ->map(function ($purchase) {
                return [
                    'id' => $purchase->id,
                    'type' => 'purchase',
                    'description' => 'Compra: ' . $purchase->concept,
                    'amount' => $purchase->amount,
                    'date' => $purchase->created_at->format('Y-m-d H:i:s'),
                    'icon' => 'shopping_bag',
                    'entity' => $purchase
                ];
            });

        $transactions = $sales->concat($expenses)
            ->sortByDesc('date')
            ->take(5);

        return $transactions->values()->all();
    }

    public function downloadProductsReport(Request $request)
    {
        $format = $request->input('format', 'excel');
        $user = $request->user();

        $products = Product::select('id', 'name', 'price', 'cost', 'stock')
            ->where('user_id', $user->id)
            ->get();

        if ($format == 'pdf') {
            $pdf = Pdf::loadView('reports.products', compact('products'));
            $fileName = 'catalogo_de_productos_' . Carbon::now()->format('Ymd_His') . '.pdf';
            return $pdf->download($fileName);
        } else {

            $fileName = 'catalogo_de_productos_' . Carbon::now()->format('Ymd_His') . '.xlsx';
            return Excel::download(new ProductsExport($products), $fileName);
        }
    }

    public function downloadSalesReport(Request $request)
    {
        $format = $request->input('format', 'excel');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $user = $request->user();

        $sales = Sale::where('sales.user_id', $user->id)
            ->with('product')
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                return $q->whereBetween('sales.date', [$startDate, $endDate]);
            })
            ->orderBy('sales.date', 'desc')
            ->get();



        if ($format == 'pdf') {
            $pdf = Pdf::loadView('reports.sales', compact('sales'));
            $fileName = 'reporte_ventas_' . Carbon::now()->format('Ymd_His') . '.pdf';
            return $pdf->download($fileName);
        } else {
            $fileName = 'reporte_ventas_' . Carbon::now()->format('Ymd_His') . '.xlsx';
            return Excel::download(new SalesExport($sales), $fileName);
        }
    }
    public function downloadExpensesReport(Request $request)
    {
        $format = $request->input('format', 'excel');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $user = $request->user();

        $expenses = Expense::where('user_id', $user->id)
            ->select('date', 'concept', 'amount')
            ->orderBy('date', 'desc')
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                return $q->whereBetween('expenses.date', [$startDate, $endDate]);
            })
            ->get();

        if ($format == 'pdf') {
            $pdf = Pdf::loadView('reports.expenses', compact('expenses'));
            $fileName = 'reporte_compras_' . Carbon::now()->format('Ymd_His') . '.pdf';
            return $pdf->download($fileName);
        } else {
            $fileName = 'reporte_compras_' . Carbon::now()->format('Ymd_His') . '.xlsx';
            return Excel::download(new ExpensesExport($expenses), $fileName);
        }
    }
}
