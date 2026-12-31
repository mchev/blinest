<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnswerType;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Laravel\Head\Facades\Head;

class AnswerTypeController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        return Inertia::render('Admin/AnswerTypes/Index', [
            'filters' => Request::all('search'),
            'answer_types' => AnswerType::orderBy('position')
                ->orderBy('name')
                ->filter(Request::only('search'))
                ->paginate(5)
                ->withQueryString(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        return Inertia::render('Admin/AnswerTypes/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return Response
     */
    public function store(Request $request)
    {
        Request::validate([
            'name' => ['required', 'max:50', Rule::unique('answer_types')],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        AnswerType::create([
            'name' => Request::get('name'),
            'pronoun' => Request::get('pronoun'),
            'svg_icon' => Request::get('svg_icon'),
            'position' => (int) Request::get('position'),
        ]);

        return redirect()->route('admin.answer_types.index')->with('success', __('AnswerType created'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return Response
     */
    public function edit(AnswerType $answerType)
    {
        Head::title($answerType->name);

        return Inertia::render('Admin/AnswerTypes/Edit', [
            'answer_type' => $answerType,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return Response
     */
    public function update(Request $request, AnswerType $answerType)
    {
        $answerType->update(Request::validate([
            'name' => ['required', 'max:50', Rule::unique('answer_types')->ignore($answerType->id)],
            'pronoun' => ['nullable'],
            'svg_icon' => ['nullable'],
            'position' => ['required', 'integer', 'min:0'],
        ]));

        return redirect()->back()->with('success', __('AnswerType updated'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return Response
     */
    public function destroy(AnswerType $answerType)
    {
        $answerType->delete();

        return redirect()->route('admin.answer_types.index')->with('success', __('AnswerType deleted'));
    }
}
