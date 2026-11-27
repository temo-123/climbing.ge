<?php

namespace App\Services;

use App\Services\Abstract\EmailVarificationeService;
use App\Services\ReCaptchaV3Service;

use Auth;
use Validator;
use Notification;

use App\Models\User;
use App\Models\Site;
use App\Models\User\Role;
use App\Models\User\User_role;
use App\Models\User\Non_registered_commenter;

use App\Notifications\comments\HideCommentNotification;
use App\Notifications\comments\CommentComplaintDecisionToDecisionerNotification;
use App\Notifications\comments\AdminComplaintNotification;
// use App\Notifications\comments\CommentEmailVarificationNotification;

class CommentService extends EmailVarificationeService
{
    // request `data.*` keys a commenter may set (article comments + product feedbacks)
    private const INPUT_FIELDS = ['name', 'surname', 'email', 'text', 'stars', 'have_product'];

    public static function create_comment($request, $comment_model, $comment_user_relation_modal, $prefix, $relatione_prefix)
    {
        /*
        *
        * This function upload 1 file
        *
        * Function get 5 parameters
        *
        * $image_dir            - image wai in derectory from '/public/' derectory
        * $request              - HTTP request
        * $form_value_id        - image value name in your form
        * $resize               - Image resize action (defolt it null)
        * $save_origin_image    - Save orifinal image in ./origin_img/ folder (defolt it true)
        *
        */

        $validate = (new static)->comment_validate($request);
        
        $captcha = new ReCaptchaV3Service();
        if ($captcha->isConfigured()) {
            if (empty($request->recaptcha_token) || !$captcha->verifySmart($request->recaptcha_token, request()->ip())) {
                return response()->json(['message' => 'reCAPTCHA verification failed. Please try again.'], 422);
            }
        }

        if(!$validate){
            $data = $request->data;

            $auth = auth('sanctum')->user();

            if ($auth) {
                if($auth->role->contains('slug', 'ban')){
                    return 'Your profile has been blocked. You cannot add a comment.';
                }
            }
            else{
                $validate_num = (new static)->check_non_registred_emails_violation($data['email'], $prefix, $relatione_prefix);
                if($validate_num >= 5){
                    return 'You have violated the terms of use of the site more than 5 times. You can no longer post comments';
                }
            }

            // only what the commenter types — published / admin_hidden / deleted_* / ids
            // used to be writable from the request (a guest could self-publish)
            $data = array_intersect_key((array) $data, array_flip(self::INPUT_FIELDS));
            $data['text'] = strip_tags((string) ($data['text'] ?? ''));

            $new_comment = new $comment_model;
            $new_comment->forceFill($data);
            $new_comment[$prefix.'_id'] = $request[$prefix.'_id'];
            $new_comment['published'] = $auth ? 1 : 0;
            // Eloquent save, not insertGetId(): insertGetId skipped created_at, so every
            // comment had created_at = NULL (no date in the thread, 0 on the dashboard)
            $new_comment->save();

            $activ_id = $new_comment->id;

            if ($auth) {
                // if user registred & authed created relation
                $comment_article = new $comment_user_relation_modal;
                $comment_article[$relatione_prefix.'_id'] = $activ_id;
                $comment_article['user_id'] = $auth->id;
                $comment_article->save();

                return ([
                    "message" => "Tenk you for comment",
                    "new_comment_id" => $activ_id
                ]);
            }
            else if (!$auth) {
                $user_count = User::where('email', '=', $data['email'])->count();

                if($user_count != 0){
                    // if user registred but not authed created relation
                    $user = User::where('email', '=', $data['email'])->first();

                    $new_comment = $comment_model::where('id', '=', $activ_id)->first();
                    $new_comment['published'] = 1;
                    $new_comment->save();

                    $comment_article = new $comment_user_relation_modal;
                    $comment_article[$relatione_prefix.'_id'] = $activ_id;
                    $comment_article['user_id'] = $user->id;
                    $comment_article->save();

                    // return ("Tenk you for comment ".$request->name);
                    return ([
                        "message" => "Tenk you for comment",
                        "new_comment_id" => $activ_id
                    ]);
                }
                else{
                    // dd('ffff');
                    // if user not registred & not authed created non_registered_commenters item
                    // return (new static)->created_non_registered_commenter_relation($data['email'], $activ_id, $comment_model);
                    return ([
                        "message" => (new static)->created_non_registered_commenter_relation($data['email'], $activ_id, $comment_model),
                        "new_comment_id" => $activ_id
                    ]);
                }
            }
        }
        else{
            return ("Please reload page and add comment after pdating!");
        }
    }

    public static function del_comment($id, $comment_model, $comment_user_relation, $prefix)
    {
        /*
        *
        * This function upload 1 file
        *
        * Function get 5 parameters
        *
        * $image_dir            - image wai in derectory from '/public/' derectory
        * $request              - HTTP request
        * $form_value_id        - image value name in your form
        * $resize               - Image resize action (defolt it null)
        * $save_origin_image    - Save orifinal image in ./origin_img/ folder (defolt it true)
        *
        */
        $comment = $comment_model::where('id',strip_tags($id))->first();
        $comment_user_count = $comment_user_relation::where($prefix.'_id', '=', $comment->id)->count();
        if($comment_user_count > 0){
            $comment_user = $comment_user_relation::where($prefix.'_id', '=', $comment->id)->first();
            $comment_user ->delete();
        }

        $comment ->delete();
    }

    public static function add_complaint($request, $complaint_model, $query, $prefix)
    {
        /*
        *
        * This function upload 1 file
        *
        * Function get 5 parameters
        *
        * $image_dir            - image wai in derectory from '/public/' derectory
        * $request              - HTTP request
        * $form_value_id        - image value name in your form
        * $resize               - Image resize action (defolt it null)
        * $save_origin_image    - Save orifinal image in ./origin_img/ folder (defolt it true)
        *
        */
        if (auth('sanctum')->user()) {
            $user_complaint_count = $complaint_model::where('user_id', '=', auth('sanctum')->id())->where($prefix.'_id', '=', $request[$prefix.'_id'])->count();

            if($user_complaint_count){
                return('You olrede have complaint on this comment!');
            }
            else{
                $comment_complaint = new $complaint_model;

                $comment_complaint[$prefix.'_id'] = $request[$prefix.'_id'];
                $comment_complaint->complaint = $request[$prefix.'_complaint'];
                $comment_complaint->user_id = auth('sanctum')->id();
                
                $comment_complaint->save();

                if($request[$prefix.'_complaint'] == "This is my comment"){
                    $query = $query::where($prefix.'_id', '=', $request[$prefix.'_id'])->first();
                    $query -> delete();
                }

                (new static)->admin_complaint_notification();

                return('Thank you! We will look into your complaint and let you know!');
            }
        }
        else{
            return('Plees login');
        }
    }

    public static function make_decision($request, $comment_model, $complaint_model, $commented_model, $commented_model_prefic, $prefix)
    {
        /*
        *
        * This function upload 1 file
        *
        * Function get 5 parameters
        *
        * $image_dir            - image wai in derectory from '/public/' derectory
        * $request              - HTTP request
        * $form_value_id        - image value name in your form
        * $resize               - Image resize action (defolt it null)
        * $save_origin_image    - Save orifinal image in ./origin_img/ folder (defolt it true)
        *
        */
        $comment = $comment_model::where('id', '=', $request->comment_id)->first();
        
        $complaint = $complaint_model::where('id', '=', $request->complaint_id)->first();
        $complaint_user = User::where('id', '=', $complaint->user_id)->first();

        if($request->decision == 'approve_request'){

            $comment['deleted_reason'] = $complaint->complaint;
            $comment['deleted_at'] =  date("Y-m-d H:I:s");

            (new static)->comment_hide(
                $complaint->complaint, 
                $comment['deleted_at'], 
                $comment->email, 
                $comment[$commented_model_prefic.'_id'],
                $comment->id,
                $comment_model, 
                $commented_model, 
                $commented_model_prefic,
                $prefix
            );
            (new static)->comment_complaint_decision_to_decisione_notification(
                $request->decision, 
                $complaint->complaint,
                $complaint_user->email, 
            );

            $complaint->delete();

            return 'approve_request';
        }
        else if($request->decision == 'reject_request'){
            (new static)->comment_complaint_decision_to_decisione_notification(
                $request->decision, 
                $complaint->complaint,
                $complaint_user->email, 
            );
            $complaint->delete();

            return 'reject_request';
        }
    }

    public static function comment_hide($cause, $data_time, $email, $commented_id, $comment_id, $comment_model, $commented_model, $commented_model_prefic, $prefix)
    {   
        /*
        *
        * This function upload 1 file
        *
        * Function get 5 parameters
        *
        * $image_dir            - image wai in derectory from '/public/' derectory
        * $request              - HTTP request
        * $form_value_id        - image value name in your form
        * $resize               - Image resize action (defolt it null)
        * $save_origin_image    - Save orifinal image in ./origin_img/ folder (defolt it true)
        *
        */
        $violation_count = (new static)->check_user_violation($email, $prefix, $commented_model_prefic);

        // create user ban
        if($violation_count > 5){
            $user = User::where('email', '=', $email)->first();
            $ban_role = Role::where("slug", "=", 'ban')->first();

            $user_role = User_role::where("user_id", "=", $user->id)->first();
            $user_role['role_id'] = $ban_role->id;
            $user_role->save();
        }

        $comment = $comment_model::where('id', '=', $comment_id)->first();
        // dd($comment);
        $comment['deleted_reason'] = $cause;
        $comment['deleted_at'] =  date("Y-m-d H:I:s");
        // $comment->softDeletes();
        // dd($comment);
        $comment->save();

        // $comented = $commented_model::where('id', '=', $id)->first();
        $comented = $comment->$commented_model_prefic;
        $actyve_pref = 'us_'.$commented_model_prefic;
        $us_comented = $comented->$actyve_pref;

        $info = array(  
            'cause' => $cause,
            'data_time' => $data_time,
            'comented_title' => $us_comented->title,
            'violation_count' => $violation_count,
        );

        Notification::route('mail', $email)->notify(new HideCommentNotification($info));
    }

    private static function comment_complaint_decision_to_decisione_notification($cause, $decision, $email)
    {
        $info = array(  
            'cause' => $cause,
            'decision' => $decision,
        );
        Notification::route('mail', $email)->notify(new CommentComplaintDecisionToDecisionerNotification($info));
    }

    private static function admin_complaint_notification()
    {
        $site_data = Site::first();

        Notification::route('mail', $site_data->email)->notify(new AdminComplaintNotification());
    }

    private static function created_non_registered_commenter_relation($email, $id, $comment_model){
        $non_registered_commenter_count = Non_registered_commenter::where('email', '=', $email)->count();
        $non_registered_commenter = Non_registered_commenter::where('email', '=', $email)->first();
        
        if($non_registered_commenter_count == 0){
            $non_registered_commenter = new Non_registered_commenter;
            $non_registered_commenter['email'] = $email;
            $non_registered_commenter->save();
        }
        else{
            $comm = $comment_model::where('id', '=', $id)->first();

            if ($non_registered_commenter->confirmed == 1) {
                $comm['published'] = 1;
            }
            else{
                $comm['published'] = 0;
            }

            $comm -> save();
        }
        
        return (new static)->varificate_email($email, $id);
        
    }

    public static function confirm_email($email) {
        /*
        *
        * This function upload 1 file
        *
        * Function get 5 parameters
        *
        * $image_dir            - image wai in derectory from '/public/' derectory
        * $request              - HTTP request
        * $form_value_id        - image value name in your form
        * $resize               - Image resize action (defolt it null)
        * $save_origin_image    - Save orifinal image in ./origin_img/ folder (defolt it true)
        *
        */
        
        $em = Non_registered_commenter::where('email', '=', $email)->first();
        if (!$em) {
            return;
        }
        $em['confirmed'] = 1;
        $em -> save();

        $newly_published = [];
        foreach ($em->article_comments as $art_comm) {
            if ((int) $art_comm['published'] !== 1 && $art_comm['deleted_reason'] === null && !$art_comm['admin_hidden']) {
                $newly_published[] = $art_comm->id;
            }
            $art_comm['published'] = 1;
            $art_comm -> save();
        }
        // guest replies just went public → now tell the parent's author
        \App\Services\ArticleCommentAnswerService::notify_published_answers($newly_published);
        foreach ($em->product_feedbacks as $prod_comm) {
            $prod_comm['published'] = 1;
            $prod_comm -> save();
        }
    }


    /*
    *
    * Check violation
    *
    */
    private static function check_user_violation($email, $prefix, $relatione_prefix){
        if(User::where('email', '=', $email)->count() > 0){
            $user = User::where('email', '=', $email)->first();
            $pref = $relatione_prefix.'_'.$prefix.'s';
            
            $user_comments_count = $user->$pref->count();

            if($user_comments_count > 0){
                $user_comments = $user->$pref;
                return $user_comments->where('deleted_reason', '!=', null)->count();
            }
        }
        return 0;
    }

    private static function check_non_registred_emails_violation($email, $prefix, $relatione_prefix){
        if(Non_registered_commenter::where('email', '=', $email)->count() > 0){
            $comenter = Non_registered_commenter::where('email', '=', $email)->first();
            $pref = $prefix.'_'.$relatione_prefix.'s';
            $comenter_comments_count = $comenter->$pref->count();

            if($comenter_comments_count > 0){
                $comenter_comments = $comenter->$pref;
                return $comenter_comments->where('deleted_reason', '!=', null)->count();
            }
        }
        return 0;
    }

    /*
    *
    * Validation
    *
    */
    private static function comment_validate($request)
    {
        $data = $request->validate([
            'data.name' => 'required|max:25',
            'data.surname' => 'required|max:55',
            'data.email' => 'required|email',
            'data.text' => 'required',
        ]);
    }
}
