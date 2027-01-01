<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Shop\Product_feedback;
use App\Models\Shop\User_product_feedbacks;

use App\Services\CommentService;

class ProductFeedbackController extends Controller
{
    public function get_product_feedbacks(Request $request)
    {
        $feedbacks = Product_feedback::where("product_id", '=', $request->product_id)->where("deleted_reason", '=', null)->where("published", '=', 1)->latest('id')->get()
            ->makeHidden(['email', 'admin_hidden', 'hidden_reason', 'hidden_reason_text']);   // public: no reviewer e-mail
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
}
