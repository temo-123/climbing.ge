export default {
    methods: {
        admin_all_menu(){
            const menu = [
                {
                    id: 1,
                    title: this.$t('user.nav.home'),
                    route: "/",
                },
                {
                    title: this.$t('user.nav.favorites'),
                    name: "favorites",
                    routes: [
                        {
                            name: this.$t('user.nav.favorites_favorite_products'),
                            route: "/favorite_products"
                        },
                        {
                            name: this.$t('user.nav.favorites_favorite_outdoor_area'),
                            route: "/my_favorite_outdoor_area"
                        },
                        {
                            name: this.$t('user.nav.favorites_interested_events'),
                            route: "/interested_events"
                        },
                        {
                            name: this.$t('user.nav.my_route_ascents'),
                            route: "/my_route_ascents"
                        },
                        {
                            name: this.$t('user.nav.my_mtp_ascents'),
                            route: "/my_mtp_ascents"
                        },
                    ],
                },
                {
                    title: this.$t('user.nav.guide'),
                    name: "guide",
                    routes: [
                        {
                            name: this.$t('user.nav.guide_indoor_climbing'),
                            route: "/article/indoor",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_outdoor_climbing'),
                            route: "/article/outdoor",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_sectors_and_routes'),
                            route: "/routes_and_sectors",
                            permissions: [
                                ['show', 'route'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_route_ascents'),
                            route: "/route_ascents",
                            permissions: [
                                ['show', 'route'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_mtp_ascents'),
                            route: "/mtp_ascents",
                            permissions: [
                                ['show', 'mtp'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_ice_and_mix'),
                            route: "/article/ice",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_sectors_local_images'),
                            route: "/sector_local_images",
                            permissions: [
                                ['show', 'sector_local_image'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_spot_projects'),
                            route: "/article/spot_projects",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_mountaineering'),
                            route: "/article/mount_route",
                            permissions: [
                                ['show', 'article'],
                                ['show', 'mount_massive'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_other_activity'),
                            route: "/article/other",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_news'),
                            route: "/article/news",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_security_tech_tip'),
                            route: "/article/tech_tip",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_partners'),
                            route: "/article/partners",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_special_article'),
                            route: "/article/special",
                            permissions: [
                                ['show', 'article'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_live_cameras'),
                            route: "/live_cameras",
                            permissions: [
                                ['show', 'live_camera'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_events_and_competitions'),
                            route: "/event",
                            permissions: [
                                ['show', 'event'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_local_business'),
                            route: "/local_bisnes",
                            permissions: [
                                ['show', 'local_bisnes'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_export_tips'),
                            route: "/export_tips",
                            permissions: [
                                ['show', 'export']
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('user.nav.guide_dashboard'),
                    name: "guide_tasks",
                    routes: [
                        {
                            name: this.$t('user.nav.guide_dashboard_page'),
                            route: "/guide_dashboard_page",
                            permissions: [
                                ['show', 'guide_task'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_task_panel'),
                            route: "/guide_task_panel",
                            permissions: [
                                ['show', 'guide_task'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.guide_my_tasks'),
                            route: "/team_member_tasks_page",
                            permissions: [
                                ['show', 'team'],
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('user.nav.shop'),
                    name: "shop",
                    routes: [
                        // {
                        //     name: "My purchases",
                        //     route: "/purchases"
                        // },
                        {
                            name: this.$t('user.nav.shop_products_and_categories'),
                            route: "/products_and_categories",
                            permissions: [
                                ['show', 'product'],
                                ['show', 'product_category'],
                                ['show', 'product_option'],
                                ['show', 'sale_code'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_warehouses'),
                            route: "/warehouses",
                            permissions: [
                                ['show', 'warehouse'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_quick_sale'),
                            route: "/order/quick_sale",
                            permissions: [
                                ['sell_own', 'warehouse'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_all_tours'),
                            route: "/all_tours_list",
                            permissions: [
                                ['show', 'tour'],
                                ['show', 'tour_category'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_services'),
                            route: "/services_list",
                            permissions: [
                                ['show', 'services'],
                            ]
                        },
                    ],
                },
                {
                    title: this.$t('user.nav.shop_dashboard'),
                    name: "shop_tasks",
                    routes: [
                        // staff "Today": orders to pack, rentals due, trips today, low stock (docs/FUNCTIONS_DOCS/shop/today_page.md)
                        {
                            name: this.$t('user.nav.today'),
                            route: "/today",
                            permissions: [
                                ['show', 'order'],
                                ['show', 'gear_rental'],
                                ['show', 'tour_reservation'],
                                ['show', 'product'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_dashboard_page'),
                            route: "/shop_dashboard_page",
                            permissions: [
                                ['show', 'shop_task'],
                            ]
                        },
                        // orders table (moved here from the Shop group)
                        {
                            name: this.$t('user.nav.shop_all_orders'),
                            route: "/order/all_orders",
                            permissions: [
                                ['show', 'order'],
                            ]
                        },
                        // pick list for open orders (barcode check) + stock alerts (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md)
                        {
                            name: this.$t('user.nav.pick_list'),
                            route: "/pick_list",
                            permissions: [
                                ['show', 'order'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.stock_alerts'),
                            route: "/stock_alerts",
                            permissions: [
                                ['show', 'product'],
                            ]
                        },
                        // tour reservations dashboard (stats + calendar + table)
                        {
                            name: this.$t('user.nav.shop_all_tours_reservations'),
                            route: "/all_tours_reservations_list",
                            permissions: [
                                ['show', 'tour_reservation'],
                            ]
                        },
                        // gear rental: rentals, gear list, rental warehouses
                        {
                            name: this.$t('user.nav.shop_gear_rental'),
                            route: "/gear_rental",
                            permissions: [
                                ['show', 'gear_rental'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_task_panel'),
                            route: "/shop_task_panel",
                            permissions: [
                                ['show', 'shop_task'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.shop_my_tasks'),
                            route: "/shop_worker_tasks_page",
                            permissions: [
                                ['show', 'shop_task'],
                            ]
                        },
                    ],
                },
                {
                    // tour guides (role Guide, admins: tour_guide › show) — its own main group
                    // right under Shop Dashboard, for everyone with the permission. Called
                    // "Tour guide" so it can't be mixed up with the Guidebook groups.
                    title: this.$t('user.nav.tour_guide_group'),
                    name: "tour_guide",
                    routes: [
                        {
                            name: this.$t('user.nav.guide_page'),
                            route: "/guide_page",
                            permissions: [
                                ['show', 'tour_guide'],
                            ],
                        },
                        {
                            name: this.$t('user.nav.guide_tours_reservations'),
                            route: "/user_tours_reservations_list",
                            permissions: [
                                ['show', 'tour_guide'],
                            ],
                        },
                        // trip sheet, days off, fee statement, guest requests, reviews (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md)
                        {
                            name: this.$t('user.nav.tour_trip_tools'),
                            route: "/tour_trip_tools",
                            permissions: [
                                ['show', 'tour_guide'],
                                ['show', 'tour_reservation'],
                            ],
                        },
                    ],
                },
                {
                    title: this.$t('user.nav.blog'),
                    name: "blog",
                    routes: [
                        {
                            name: this.$t('user.nav.blog_posts'),
                            route: "/posts",
                            permissions: [
                                ['show', 'post'],
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('user.nav.films'),
                    name: "films",
                    routes: [
                        {
                            name: this.$t('user.nav.films_list'),
                            route: "/films",
                            permissions: [
                                ['show', 'film'],
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('common.summit'),
                    name: "summit",
                    routes: [
                        {
                            name: this.$t('user.nav.summit_summits'),
                            route: "/summits",
                            permissions: [
                                ['show', 'summit'],
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('user.nav.training'),
                    name: "training",
                    routes: [
                        {
                            name: this.$t('user.nav.training_workouts'),
                            route: "/trainings",
                            permissions: [
                                ['show', 'training'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.training_plans'),
                            route: "/training_plans",
                            permissions: [
                                ['show', 'training_plan'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.training_categories'),
                            route: "/training_categories",
                            permissions: [
                                ['show', 'training_category'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.training_payments'),
                            route: "/training_payments",
                            permissions: [
                                ['show', 'training_payment'],
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('user.nav.partner_organizations'),
                    name: "partner_organizations",
                    routes: [
                        {
                            name: this.$t('user.nav.partner_organizations_list'),
                            route: "/partner_organizations",
                            permissions: [
                                ['show', 'partner_organization'],
                            ]
                        },
                    ]
                },
                {
                    title: this.$t('user.nav.site_options'),
                    name: "site_options",
                    routes: [
                        {
                            name: this.$t('user.nav.site_options_about_us'),
                            route: "/site_info",
                            permissions: [
                                ['show', 'site_data'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_coefficients'),
                            route: "/coefficients",
                            permissions: [
                                ['show', 'coefficient'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_seo'),
                            route: "/seo_dashboard",
                            permissions: [
                                ['show', 'seo'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_head_sliders'),
                            route: "/head_sliders_images",
                            permissions: [
                                ['show', 'head_slider'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_users_and_permissions'),
                            route: "/users_list",
                            // + guest commenters and notification tabs (old pages merged in)
                            permissions: [
                                ['show', 'user'],
                                ['show', 'commenter'],
                                ['show', 'user_notification'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_multimedia_and_database'),
                            route: "/multimedia",
                            permissions: [
                                ['show', 'database'],
                                ['show', 'export'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_mail'),
                            route: "/mail",
                            permissions: [
                                ['show', 'mail'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_seasonal'),
                            route: "/seasonal_campaigns",
                            permissions: [
                                ['show', 'seasonal_campaign'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_all_comments'),
                            route: "/comments_and_reviews",
                            permissions: [
                                ['show', 'comment'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_all_routes_reviews'),
                            route: "/all_routes_reviews",
                            permissions: [
                                ['show', 'comment'],
                            ]
                        },
                        {
                            name: this.$t('user.nav.site_options_content_reports'),
                            route: "/content_reports",
                            permissions: [
                                ['show', 'content_report'],
                            ]
                        },
                    ],
                },
            ]

            // All routes above are hardcoded absolute paths (e.g. "/favorite_products")
            // with no locale prefix. Without this, following any of these links while
            // browsing in Georgian silently drops back to English, since the app's
            // locale is derived from the URL prefix on every navigation.
            const prefix = this.$i18n && this.$i18n.locale === 'ka' ? '/ka' : ''
            const applyPrefix = (items) => {
                items.forEach(item => {
                    if (item.route) item.route = prefix + item.route
                    if (item.routes) applyPrefix(item.routes)
                })
            }
            applyPrefix(menu)

            return menu
        }
    }
}
