<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $user_id = $request->user()->id;





        if ($request->has('search')) {

            $expenses = Expense::where('user_id', $user_id)->where(function ($query) use ($request) {
                $isPostgreSQL = DB::connection()->getDriverName() === 'pgsql';
                $likeOperator = $isPostgreSQL ? 'ILIKE' : 'LIKE';

                $query->where('concept', $likeOperator, '%' . $request->search . '%')
                    ->orWhere('id', $likeOperator, '%' . $request->search . '%');
            })->orderBy('id', 'desc')->paginate(15);

            $expenses->appends(['search' => $request->search]);
        } else {
            $expenses = Expense::where('user_id', $user_id)->orderBy('id', 'desc')->paginate(15);
        }

        return response()->json($expenses);
    }

    public function store(Request $request)
    {
        $user_id = $request->user()->id;

        $request->validate([
            'concept' => 'required',
            'amount' => 'required',
            'date' => 'date',
        ]);

        $expense = Expense::create([
            'concept' => $request->concept,
            'amount' => $request->amount,
            'date' => $request->date ?? now(),
            'user_id' => $user_id,
        ]);

        return response()->json($expense);
    }

    public function update(Request $request, $id)
    {
        $user_id = $request->user()->id;

        $expense = Expense::where('user_id', $user_id)->where('id', $id)->first();

        if (!$expense) {
            return response()->json(['message' => 'Expense not found'], 404);
        }

        if ($request->has('concept')) {
            $expense->concept = $request->concept;
        }
        if ($request->has('amount')) {
            $expense->amount = $request->amount;
        }
        if ($request->has('date')) {
            $expense->date = $request->date;
        }

        $expense->save();

        return response()->json($expense);
    }
    public function destroy(Request $request, $id)
    {
        $user_id = $request->user()->id;

        $expense = Expense::where('user_id', $user_id)->where('id', $id)->first();

        if (!$expense) {
            return response()->json(['message' => 'Expense not found'], 404);
        }

        $expense->delete();

        return response()->json(['message' => 'Expense deleted']);
    }
    public function show(Request $request, $id)
    {
        $user_id = $request->user()->id;

        $expense = Expense::where('user_id', $user_id)->where('id', $id)->first();

        if (!$expense) {
            return response()->json(['message' => 'Expense not found'], 404);
        }

        return response()->json($expense);
    }
}
