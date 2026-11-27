<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Auth;

use App\Models\User;
use App\Models\Shop\Product;
use App\Models\Shop\Product_feedback;
use App\Models\Shop\User_product_feedbacks;
use App\Models\Shop\Product_feedback_complaint;
use App\Models\Shop\Product_feedback_query;

use App\Services\CommentService;

class ProductFeedbackController extends Controller
{
    public function get_all_feedbacks()
    {
        if(Product_feedback::count() > 0){
            $all_feedbacks = Product_feedback::latest('id')->get();   // newest first
            
            $feedbacks = [];
            foreach ($all_feedbacks as $feedback) {
                array_push($feedbacks, [
                    'feedback' => $feedback, 
                    'locale_product' => $feedback->product->us_product,
                    'global_product' => $feedback->product
                ]);
            }
            
            return $feedbacks;
        }
    }

    public function get_user_feedbacks()
    {
        $user_id = auth()->user()->id;

        if(user::where("id", "=", $user_id)->count() > 0){
            $user = auth()->user();
            
            if($user->product_feedbacks != null){
                $user_feedbacks = $user->product_feedbacks()->latest('product_feedbacks.id')->get();
                $feedbacks = [];
                foreach ($user_feedbacks as $feedback) {
                    
                    array_push($feedbacks, [
                        'feedback' => $feedback, 
                        'locale_product' => $feedback->product->us_product,
                        'global_product' => $feedback->product
                    ]);
                }
                
                return $feedbacks;
            }
        }
    }

    public function get_product_feedbacks(Request $request)
    {
        $feedbacks = Product_feedback::where("product_id", '=', $request->product_id)->where("deleted_reason", '=', null)->where("published", '=', 1)->latest('id')->get();
        $feedback_array = [];

        foreach ($feedbacks as $feedback) {
            $feedback_user = $feedback->user()->select(['users.id', 'users.name', 'users.surname', 'users.image'])->first();
            array_push($feedback_array, ['feedback' => $feedback, 'user' => $feedback_user]);
        }

        return $feedback_array;
    }

    public function create_feedback(Request $request)
    {
        // one feedback per e-mail *per product* (it used to block every other product too)
        $user = Product_feedback::where("email", "=", $request['data']['email'] ?? '')
            ->where('product_id', '=', $request->product_id)
            ->whereNull('deleted_reason')
            ->count();

        if($user == 0){
            return CommentService::create_comment($request, Product_feedback::class, User_product_feedbacks::class, 'product', 'feedback');
            // return 'Thenks for your feedback!';
        }
        else{
            return "You already have feedback for this product! You don't can add another feedback!";
        }
    }

    public function add_feedback_complaint(Request $request)
    {
        return CommentService::add_complaint($request, Product_feedback_complaint::class, 'product', 'feedback');
    }
    
    public function get_actyve_feedback($feedback_id)
    {
        return Product_feedback::where('id',strip_tags($feedback_id))->first();
    }

    public function hide_feedback(Request $request, $feedback_id)
    {
        $feedback = Product_feedback::find($feedback_id);
        if ($feedback) {
            $data = $request->input('data', []);
            $feedback->published = 0;
            $feedback->deleted_reason = $data['complaint'] ?? 'hidden';
            $feedback->save();
        }
        return response()->json(['success' => true]);
    }

    public function admin_hide_feedback(Request $request, $feedback_id)
    {
        $feedback = Product_feedback::find($feedback_id);
        if ($feedback) {
            $feedback->published = 0;
            $feedback->admin_hidden = 1;
            $feedback->hidden_reason = $request->input('hidden_reason');
            $feedback->hidden_reason_text = $request->input('hidden_reason_text');
            $feedback->deleted_reason = $request->input('hidden_reason');
            $feedback->save();
        }
        return response()->json(['success' => true]);
    }

    public function user_hide_feedback($feedback_id)
    {
        $user = auth()->user();
        $feedback = $user->product_feedbacks()->find($feedback_id);
        if (!$feedback) return response()->json(['error' => 'Not found'], 404);
        $feedback->published = 0;
        $feedback->save();
        return response()->json(['success' => true]);
    }

    public function user_show_feedback($feedback_id)
    {
        $user = auth()->user();
        $feedback = $user->product_feedbacks()->find($feedback_id);
        if (!$feedback) return response()->json(['error' => 'Not found'], 404);
        if ($feedback->admin_hidden) {
            return response()->json(['error' => 'Hidden by admin', 'admin_hidden' => true], 403);
        }
        $feedback->published = 1;
        $feedback->save();
        return response()->json(['success' => true]);
    }

    public function edit_feedback(Request $request, $feedback_id)
    {
        $feedback = Product_feedback::find($feedback_id);
        if ($feedback) {
            if ($request->has('stars')) $feedback->stars = $request->input('stars');
            if ($request->has('text'))  $feedback->text  = $request->input('text');
            $feedback->save();
        }
        return response()->json(['success' => true]);
    }

    public function confirm_email(Request $request)
    {
        return CommentService::confirm_email($request->email);
    }
}
