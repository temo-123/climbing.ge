<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;

use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;

use App\Models\User\Role;
use App\Models\User\Permission;
use App\Models\User\User_adreses;
use App\Models\User\user_notification;
// use App\Models\User\Social_account;
use App\Models\User\User_site;

use App\Models\Guide\Comment;
use App\Models\Guide\Sport_route_review;
use App\Models\Guide\Favorite_outdoor_area;
use App\Models\Guide\Interested_event;

use App\Models\Shop\Product_feedback;
use App\Models\Shop\Favorite_product;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;

use App\Models\Films\Favorite_film;
use App\Models\Summit\SummitAscent;

use App\Services\CoefficientService;

class User extends Authenticatable implements MustVerifyEmail
{
    // use HasFactory;
    use HasApiTokens, HasFactory, Notifiable;

    // getAllPermissions() cache. Declared so it's a plain PHP property: undeclared,
    // Eloquent treated it as a column and any save() of the user after a permission
    // check in the same request failed ("Unknown column '_permissionsCache'").
    protected $_permissionsCache = null;

    // A guide leaving (account deleted by the user or an admin): hand their tours over first —
    // next guide becomes general, their open reservations move with the usual mails.
    // Without this the user_tours cascade left tours with no general guide and
    // reservations with nobody in charge (TourGuideService::release_user).
    protected static function booted()
    {
        static::deleting(function (User $user) {
            \App\Services\TourGuideService::release_user($user);
        });

        // A password the user chose (reset, change, social "create password", admin) replaces
        // the random one a social sign-up starts with → account/delete asks for it again.
        static::saving(function (User $user) {
            if ($user->exists && $user->isDirty('password') && !$user->isDirty('password_is_random')) {
                $user->password_is_random = false;
            }
        });
    }

    // public function getAuthIdentifierName(){}
    // public function getAuthIdentifier(){}
    // public function getAuthPassword(){}
    // public function getRememberToken(){}
    // public function setRememberToken($value){}
    // public function getRememberTokenName(){}

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'surname',
        'email',
        'phone_number',
        'birthday',
        'country',
        'city',
        'my_bio',

        'password',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token', 'password_is_random',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'is_team_member' => 'boolean',
        'animations' => 'boolean',
        'use_offline_data_on_mobile' => 'datetime',   // last offline-guidebook download in the mobile app (get_options/offline_download)
        'onboarded_at' => 'datetime',
        'password_is_random' => 'boolean',
    ];

    /**
    * @param string|array $roles
    */
    public function authorizeRoles($roles)
    {
        if (is_array($roles)) {
            return $this->hasAnyRole($roles) || abort(401, 'This action is unauthorized. (parmisions error)');
        }
        return $this->hasRole($roles) || abort(401, 'This action is unauthorized. (parmisions error)');
    }
    /**
    * Check multiple roles
    * @param array $roles
    */
    public function hasAnyRole($roles)
    {
        return null !== $this->role()->whereIn('name', $roles)->first();
    }
    /**
    * Check one role
    * @param string $role
    */
    public function hasRole($role)
    {
        return null !== $this->role()->where('name', $role)->first();
    }

    /**
    * Check if user has ban role
    * @return bool
    */
    public function isBanned()
    {
        return null !== $this->role()->where('slug', 'ban')->first();
    }

    /** Minimum age for using account functions (docs/FUNCTIONS_DOCS/global/age_restriction.md) */
    const MIN_AGE = 13;

    /**
    * Younger than MIN_AGE by the stored birthday. No birthday → not underage
    * (old accounts are asked to add it in Options).
    * @return bool
    */
    public function isUnderage(): bool
    {
        if (empty($this->birthday)) return false;
        try {
            return \Carbon\Carbon::parse($this->birthday)->age < self::MIN_AGE;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check if user has permission for a specific subject and action.
     * Loads roles+permissions once per request and caches in-memory.
     */
    public function hasPermissionFor($subject, $action)
    {
        $allPermissions = $this->getAllPermissions();

        foreach ($allPermissions as $permission) {
            if ($permission->subject === $subject && $permission->action === $action) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return a flat collection of all permissions (direct + via roles).
     * Result is cached on the model instance for the lifetime of the request.
     */
    public function getAllPermissions()
    {
        if (isset($this->_permissionsCache)) {
            return $this->_permissionsCache;
        }

        $direct = $this->permissions()->get();

        $viaRoles = $this->role()->with('permissions')->get()
            ->pluck('permissions')
            ->flatten();

        $this->_permissionsCache = $direct->merge($viaRoles)->unique('id');

        return $this->_permissionsCache;
    }



    public function role()
    {
    //   return $this->belongsToMany(Role::class, 'user_role');
        return $this->belongsToMany(Role::class, 'user_role', 'user_id', 'role_id');
    }

    public function permissions()
    {
      return $this->belongsToMany(Permission::class, 'user_permissions', 'user_id', 'permission_id');
    }

    // The single warehouse a "warehouse › sell_own" user is restricted to sell
    // from — see ProductService::resolveEffectiveWarehouseId().
    public function warehouseAssignment()
    {
        return $this->hasOne(\App\Models\User\Warehouse_user::class, 'user_id');
    }



    public function adreses()
    {
		  return $this->hasMany(User_adreses::class, 'user_id');
    }
    public function sites()
    {
		  return $this->hasMany(User_site::class, 'user_id');
    }
    public function notification_list()
    {
		  return $this->hasOne(user_notification::class, 'user_id');
    }

    public function sendEmailVerificationNotification()
    {
        $this->notify(new \App\Notifications\VerifyEmail);
    }
    // public function social_acount()
    // {
    //     return $this->hasOne(Social_account::class, 'user_id');
    // }


    /*
    *   User cooments & rewiew
    */
    public function article_comments()
    {
      return $this->belongsToMany(Comment::class, 'article_comment_user', 'user_id', 'comment_id');
    }
	// public function sport_route_reviews()
	// {
	// 	return $this->belongsToMany(Sport_route_review::class, 'sport_route_review_user', 'user_id', 'review_id');
	// }
	// public function product_feedbacks()
	// {
    //     return $this->belongsToMany(Product_feedback::class, 'product_feedback_user', 'user_id', 'feedback_id');
	// }
	public function sport_route_reviews()
	{
		return $this->hasMany(Sport_route_review::class, 'user_id');
	}
	public function mtp_reviews()
	{
		return $this->hasMany(\App\Models\Guide\Mtp_review::class, 'user_id');
	}
	public function product_feedbacks()
	{
        // return $this->hasMany(Product_feedback::class, 'user_id');
        return $this->belongsToMany(Product_feedback::class, 'user_product_feedbacks', 'user_id', 'feedback_id');

	}


    /*
    *   User favorites
    */
    public function favorite_products()
    {
		  return $this->hasMany(Favorite_product::class, 'user_id');
    }
    public function favorite_outdoors()
    {
		  return $this->hasMany(Favorite_outdoor_area::class, 'user_id');
    }
    public function favorite_films()
    {
		  return $this->hasMany(Favorite_film::class, 'user_id');
    }
    public function interested_events()
    {
		  return $this->hasMany(Interested_event::class, 'user_id');
    }

    public function training_workouts()
    {
        return $this->hasMany(\App\Models\Training\UserWorkout::class, 'user_id');
    }

    public function training_plan_states()
    {
        return $this->hasMany(\App\Models\Training\UserPlanState::class, 'user_id');
    }

    public function training_history()
    {
        return $this->hasMany(\App\Models\Training\UserTrainingHistory::class, 'user_id');
    }

    public function partner_organization_member()
    {
        return $this->hasOne(\App\Models\PartnerOrganization\PartnerOrganizationMember::class, 'user_id');
    }


    /*
    *   User product and orders
    */
    // Orders are accessed through products - see get_user_purchules() method in OrderController
    // public function purchases()
    // {
    //     return $this->hasMany(Order::class, 'user_id');
    // }
    // public function orders()
    // {
    //     return $this->belongsToMany(Order::class, 'user_products', 'user_id', 'product_id');
    // }
    public function products()
    {
        return $this->belongsToMany(Product::class, 'user_products', 'user_id', 'product_id')->latest('id');
    }


    /*
    *   User tour and reservation
    */
    public function tours()
    {
        return $this->belongsToMany(Tour::class, 'user_tours', 'user_id', 'tour_id');
    }
    public function reservation()
    {
        return $this->belongsToMany(Tour_reservation::class, 'tour_reservations_users', 'user_id', 'reservation_id')->latest('id');
    }

    public function ascents()
    {
        return $this->belongsToMany(SummitAscent::class, 'summit_ascent_users', 'user_id', 'ascent_id');
    }

    public function donations()
    {
        return $this->hasMany(\App\Models\Guide\Donation::class, 'user_id');
    }

    public function route_ascents()
    {
        return $this->hasMany(\App\Models\Guide\RouteAscent::class, 'user_id');
    }

    public function mtp_ascents()
    {
        return $this->hasMany(\App\Models\Guide\MtpAscent::class, 'user_id');
    }

    /**
     * Point categories: aggregate alias => [relation, coefficient slug, visibility filter].
     * Only publicly visible activity earns points — unpublished / admin-hidden
     * reviews and comments don't count. Points are computed on the fly, weighted
     * by the admin-editable points_* coefficients (CoefficientService, defaults
     * in config/coefficients.php), rather than tracked in a ledger table.
     */
    public static function pointsCategories(): array
    {
        $visible = fn($table) => fn($q) => $q->where($table . '.published', 1)->where($table . '.admin_hidden', 0);

        return [
            'route_review_count' => ['sport_route_reviews', 'points_route_review', $visible('sport_route_reviews')],
            'mtp_review_count'   => ['mtp_reviews',         'points_mtp_review',   $visible('mtp_reviews')],
            'ascent_count'       => ['ascents',             'points_ascent',       null],
            'route_ascent_count' => ['route_ascents',       'points_route_ascent', null],
            'mtp_ascent_count'   => ['mtp_ascents',         'points_mtp_ascent',   null],
            'comment_count'      => ['article_comments',    'points_comment',      $visible('article_comments')],
        ];
    }

    public function pointsTotal(): int
    {
        $user = static::whereKey($this->getKey())->withPointsCounts()->first();

        return $user ? static::pointsFromCounts($user) : 0;
    }

    /**
     * Adds the pointsCategories() *_count aggregates to a User query in a
     * single pass — pair with User::pointsFromCounts() once the rows are
     * loaded, or orderByRaw(User::pointsOrderByExpression()) to sort by it.
     */
    public function scopeWithPointsCounts($query)
    {
        $counts = [];
        foreach (static::pointsCategories() as $alias => [$relation, , $filter]) {
            $counts[$relation . ' as ' . $alias] = $filter ?? fn($q) => $q;
        }

        return $query->withCount($counts);
    }

    public static function pointsFromCounts($user): int
    {
        $total = 0;
        foreach (static::pointsCategories() as $alias => [, $slug]) {
            $total += (int) ($user->{$alias} ?? 0) * (int) CoefficientService::get($slug);
        }

        return $total;
    }

    /**
     * Raw SQL expression combining the withPointsCounts() aggregates into a
     * weighted total, for ORDER BY / HAVING on climber listings (the weighted
     * sum can't be expressed as a single Eloquent column).
     */
    public static function pointsOrderByExpression(): string
    {
        $parts = [];
        foreach (static::pointsCategories() as $alias => [, $slug]) {
            $parts[] = sprintf('%s * %d', $alias, (int) CoefficientService::get($slug));
        }

        return '(' . implode(' + ', $parts) . ')';
    }

    public function following()
    {
        return $this->belongsToMany(User::class, 'user_follows', 'follower_id', 'followed_id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'user_follows', 'followed_id', 'follower_id');
    }

    public function isFollowing($userId): bool
    {
        return $this->following()->where('users.id', $userId)->exists();
    }

    // Users this user blocked (App Store 1.2) — docs/FUNCTIONS_DOCS/user/user_blocks.md
    public function blocked_users()
    {
        return $this->belongsToMany(User::class, 'user_blocks', 'user_id', 'blocked_user_id')->withTimestamps();
    }
}
