<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectPIC;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class ProjectController extends Controller
{
    public function createProject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'description' => 'required|string',
            // 'order_date' => 'nullable|date_format:Y-m-d',
            // 'delivery_date' => 'nullable|date_format:Y-m-d',
            'customer_id' => 'required|exists:customers,id',
            'pic' => 'required',
            'pic.*.pic_id' => [
                'required_with:pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'status' => 'required|boolean',
            // 'progress' => 'nullable'
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        DB::beginTransaction();

        try {
            //Create Project
            $project = Project::create([
                'name' => $request->name,
                'description' => $request->description,
                // 'order_date' => $request->order_date,
                // 'delivery_date' => $request->delivery_date,
                'customer_id' => $request->customer_id,
                'status' => $request->status
                // 'progress' => $request->progress
            ]);

            if ($project) {
                //Create Project PIC
                foreach ($request->pic as $p) {
                    ProjectPIC::create([
                        'pic_id' => $p['pic_id'],
                        'project_id' => $project->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create new project.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to add new project : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to add new project.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getProject(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);
        $project = Project::with(['pic.employee', 'customer',])
            ->orderBy('project_pid', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $project->map(function ($project) {
            // Map the PIC information
            $pic = $project->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $project->id,
                'project_pid' => $project->project_pid,
                'name' => $project->name,
                'description' => $project->description,
                // 'order_date' => $project->order_date,
                // 'delivery_date' => $project->delivery_date,
                'customer' => $project->customer,
                'status' => $project->status,
                // 'progress' => $project->progress,
                'pic' => $pic
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $project->currentPage(),
                'per_page' => $project->perPage(),
                'total' => $project->total(),
                'last_page' => $project->lastPage(),
            ],
            'meta' => [
                'message' => 'Project data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getAllProject(Request $request)
    {
        $project = Project::with(['pic.employee', 'customer',])
            ->orderBy('project_pid', 'desc')
            ->get();

        $data = $project->map(function ($project) {
            // Map the PIC information
            $pic = $project->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $project->id,
                'project_pid' => $project->project_pid,
                'name' => $project->name,
                'description' => $project->description,
                // 'order_date' => $project->order_date,
                // 'delivery_date' => $project->delivery_date,
                'customer' => $project->customer,
                'status' => $project->status,
                // 'progress' => $project->progress,
                'pic' => $pic
            ];
        });

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Project data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateProject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'description' => 'required|string',
            // 'order_date' => 'required|date_format:Y-m-d',
            // 'delivery_date' => 'required|date_format:Y-m-d',
            'customer_id' => 'required|exists:customers,id',
            'pic_new' => 'required',
            'pic_new.*.pic_id' => [
                'required_with:pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new|boolean',
            'status' => 'required|boolean',
            // 'progress' => 'required|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        DB::beginTransaction();

        try {
            // Update Project
            $project = Project::where('id', $request->id)->first();

            if ($project) {

                $project->name = $request->name;
                $project->description = $request->description;
                // $project->order_date = $request->order_date;
                // $project->delivery_date = $request->delivery_date;
                $project->customer_id = $request->customer_id;
                $project->status = $request->status;
                // $project->progress = $request->progress;
                $project->save();

                // Get existing PICs for the project
                $existingPics = ProjectPIC::where('project_id', $request->id)->get()->keyBy('pic_id');

                // Process PIC updates and creations
                foreach ($request->pic_new as $pic) {
                    if ($existingPics->has($pic['pic_id'])) {
                        // Update existing PIC
                        $existingPic = $existingPics->get($pic['pic_id']);
                        $existingPic->update([
                            'is_pic_internal' => $pic['is_pic_internal']
                        ]);
                    } else {
                        // Create new PIC
                        ProjectPIC::create([
                            'pic_id' => $pic['pic_id'],
                            'project_id' => $request->id,
                            'is_pic_internal' => $pic['is_pic_internal']
                        ]);
                    }
                }

                // Determine PICs to delete (those not in the `pic_new` array)
                $picNewIds = array_column($request->pic_new, 'pic_id');
                $picsToDelete = $existingPics->filter(function ($pic) use ($picNewIds) {
                    return !in_array($pic->pic_id, $picNewIds);
                })->pluck('id');

                // Delete obsolete PICs
                ProjectPIC::whereIn('id', $picsToDelete)->delete();

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully update project.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to update project : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to update project.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }
}
