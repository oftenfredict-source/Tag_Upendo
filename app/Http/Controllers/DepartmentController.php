<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Member;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DepartmentController extends Controller
{
    public function index()
    {
        $departments = Department::withCount('members')->with('members')->latest()->get();
        $allMembers = Member::orderBy('name')->get();
        return view('departments.index', compact('departments', 'allMembers'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:departments,name',
        ]);

        $department = Department::create($validated);

        ActivityLogger::log(
            'department.create',
            __('Created department: :name', ['name' => $department->name])
        );

        return back()->with('success', __('Department created successfully.'));
    }

    public function update(Request $request, Department $department)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:departments,name,'.$department->id,
        ]);

        $oldName = $department->name;
        $department->update($validated);

        ActivityLogger::log(
            'department.update',
            __('Updated department: :old to :new', ['old' => $oldName, 'new' => $department->name])
        );

        return back()->with('success', __('Department updated successfully.'));
    }

    public function destroy(Department $department)
    {
        $name = $department->name;

        DB::transaction(function () use ($department) {
            $department->members()->update(['department_id' => null]);
            $department->delete();
        });

        ActivityLogger::log(
            'department.delete',
            __('Deleted department: :name', ['name' => $name])
        );

        return back()->with('success', __('Department deleted successfully.'));
    }

    public function assignMember(Request $request, Department $department)
    {
        $request->validate([
            'member_id' => 'required|exists:members,id',
        ]);

        $member = Member::find($request->member_id);
        $member->update(['department_id' => $department->id]);

        return back()->with('success', __(':name has been assigned to :department successfully.', [
            'name' => $member->name,
            'department' => $department->name,
        ]));
    }
}
