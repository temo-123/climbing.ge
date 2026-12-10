import { createRouter, createWebHistory } from "vue-router";
import { h } from "vue";
import { RouterView } from "vue-router";

import NotFound from '../components/errors/404Component.vue'
import BannedPage from '../components/user/pages/BannedPageComponent.vue'

import login from '../components/auth/LoginComponent.vue'
import register from '../components/auth/RegisterComponent.vue'

import forget_pass from '../components/auth/reset_password/ForgetPasswordComponent.vue'
import reset_pass from '../components/auth/reset_password/ResetPasswordComponent.vue'
import create_password from '../components/auth/social/CreatePasswordComponent.vue'
import callback_password from '../components/auth/social/CallbackComponent.vue'
import verify from '../components/auth/Verify.vue'

function load(component) {
    return () => import(`../components/user/pages/${component}.vue`)
}

function getLocaleRegex() {
    let reg = process.env.MIX_VUE_APP_I18N_SUPORTED_LOCALE
    
    return `(${reg})`;
}
const routes = [
{
        path: `/:locale${getLocaleRegex()}?`,
        component: {
            render() {
                return h(RouterView);
            }
        },
        children: [
            { path: '', name: 'home', component: load('HomePageComponent'), meta: { title: 'Home' } },

            // task panel + my tasks: one page each for shop and guide tasks (docs/FRONTEND/ADMIN_PAGES_AUDIT.md)
            { path: 'tasks/:section(shop|guide)?', name: 'taskPanel', component: load('dashboards/TaskPanelPage'), meta: {title: 'Tasks', permissions: [['show', 'shop_task'], ['show', 'guide_task']]}},
            { path: 'my_tasks/:section(shop|guide)?', name: 'myTasks', component: load('dashboards/MyTasksPage'), meta: {title: 'My Tasks', permissions: [['show', 'shop_task'], ['show', 'team']]}},
            { path: 'shop_task_panel', redirect: to => ({ name: 'taskPanel', params: { ...to.params, section: 'shop' } }) },
            { path: 'shop_dashboard_page', name: 'shopDashboardPage', component: load('dashboards/shop/ShopDashboardPageComponent'), meta: {title: 'Shop Dashboard', permissions: [['show', 'shop_task']]}},
            { path: 'shop_worker_tasks_page', redirect: to => ({ name: 'myTasks', params: { ...to.params, section: 'shop' } }) },

            { path: 'guide_task_panel', redirect: to => ({ name: 'taskPanel', params: { ...to.params, section: 'guide' } }) },
            { path: 'guide_dashboard_page', name: 'guideDashboardPage', component: load('dashboards/guide/GuideDashboardPageComponent'), meta: {title: 'Guide Dashboard', permissions: [['show', 'guide_task']]}},
            { path: 'team_member_tasks_page', redirect: to => ({ name: 'myTasks', params: { ...to.params, section: 'guide' } }) },

            { path: 'purchases', name: 'userPurchases', component: load('orders/PurchasesPage'), meta: {title: 'My Purchases'}},
            // same page as /purchases (old mail links)
            { path: 'order/user_orders', name: 'userOrders', redirect: to => ({ name: 'userPurchases', params: to.params, query: to.query }) },
            { path: 'my_gear_rentals', name: 'myGearRentals', component: load('rentals/MyRentalsPage'), meta: {title: 'My Gear Rentals'}},
            { path: 'order/all_orders', name: 'allOrders', component: load('orders/allOrderPageComponent'), meta: {title: 'All Orders', permissions: [['show', 'order']]}},
            // Minimal sale-creation entry point for warehouse-restricted sellers — the
            // full Orders page requires 'show'/'order' just to load its order list, which
            // a 'warehouse'/'sell_own' user should never see. This route/page skips that
            // entirely and just exposes the same AddCustomOrderModal.
            { path: 'order/quick_sale', name: 'quickSale', component: load('orders/QuickSaleComponent'), meta: {title: 'Quick Sale', permissions: [['sell_own', 'warehouse'], ['add', 'order']]}},

            { path: 'order/decloration/order_decloration/:payment/:adres/:discount?', name: 'orderDecloration', component: load('orders/decloration/orderDeclorationPageComponent'), meta: {title: 'Order Summary'}},
            { path: 'order/decloration/order_payment', name: 'orderPayment', component: load('orders/decloration/orderPaymentPageComponent'), meta: {title: 'Checkout'}},
            { path: 'order/decloration/confirm_order/:order_decloration?', name: 'confirmOrder', component: load('orders/decloration/confirmOrderPageComponent'), meta: {title: 'Order Placed'}},
            { path: 'payment/success', name: 'paymentSuccess', component: load('orders/PaymentSuccessPage'), meta: {title: 'Payment Success'}},
            { path: 'payment/cancel',  name: 'paymentCancel',  component: load('orders/PaymentCancelPage'),  meta: {title: 'Payment Cancelled'}},

            { path: 'order/confirm_order/:order_id/user/:user_id/token/:token', name: 'mailConfirmOrder', component: load('orders/decloration/mailOrderConfirmComponent'), meta: {title: 'Confirm Order'}},

            { path: 'posts', name: 'posts', component: load('posts/PostsListComponent'), meta: {title: 'Blog Posts', permissions: [['show', 'post']]}},
            { path: 'post/add', name: 'add_post', component: load('posts/AddPostFormComponent'), meta: {title: 'Add Post', permissions: [['show', 'post']]}},
            { path: 'post/edit/:id', name: 'edit_post', component: load('posts/EditPostFormComponent'), meta: {title: 'Edit Post', permissions: [['show', 'post']]}},

            { path: 'cart', name: 'cart', component: load('cartPageComponent'), meta: {title: 'Cart'}},
            { path: 'head_sliders_images', name: 'head_sliders_images', component: load('gallery/HeadSlidersPage'), meta: {title: 'Head Slider Images', permissions: [['show', 'head_slider']]}},
            { path: 'options', name: 'options', component: load('optionsPageComponent'), meta: {title: 'Options'}},
            { path: 'users_list', name: 'usersList', component: load('usersListPageComponent'), meta: {title: 'Users', permissions: [['show', 'user'], ['show', 'commenter'], ['show', 'user_notification']]}},

            // comments, product feedback, route + multi-pitch reviews in one page (tabs 1–4)
            { path: 'comments_and_reviews', name: 'commentsAndReviewsList', component: load('comments_&_reviews/all_actions/comments_&_reviews_page'), meta: {title: 'Comments & Reviews', permissions: [['show', 'comment']]}},
            { path: 'content_reports', name: 'contentReports', component: load('content_reports/ContentReportsPage'), meta: {title: 'Content Reports', permissions: [['show', 'content_report']]}},
            { path: 'all_routes_reviews', redirect: to => ({ name: 'commentsAndReviewsList', params: to.params, query: { ...to.query, tab: 3 } }) },

            { path: 'my_comments_and_reviews', name: 'myCommentsAndReviewsList', component: load('comments_&_reviews/my_actions/my_comments_&_reviews_page'), meta: {title: 'My Comments & Reviews'}},
            { path: 'my_routes_review', name: 'myRoutesReview', redirect: to => ({ name: 'myCommentsAndReviewsList', params: to.params, query: { ...to.query, tab: 3 } }) },

            { path: 'favorite_films', name: 'favoriteFilmsPage', component: load('favorites/FavoriteFilmsPageComponent'), meta: {title: 'Favorite Films'}},
            { path: 'my_favorite_outdoor_area', name: 'favoriteOutdoorArea', component: load('favorites/FavoriteOutdoorAreaPageComponent'), meta: {title: 'Favorite Outdoor Areas'}},
            { path: 'interested_events', name: 'interestedEvents', component: load('favorites/InterestedEventsPageComponent'), meta: {title: 'Interested Events'}},
            { path: 'favorite_products', name: 'favoriteProducts', component: load('favorites/FavoriteProductsPageComponent'), meta: {title: 'Favorite Products'}},

            { path: 'site_info', name: 'siteInfo', component: load('siteInfo/siteInfoPageComponent'), meta: {title: 'Site Info', permissions: [['show', 'site_data']]}},

            // the component files of these routes no longer exist (page failed to load): send them to the live page that covers it — docs/FRONTEND/ADMIN_PAGES_AUDIT.md
            { path: 'site_info/site_data_edit', redirect: to => ({ name: 'siteGlobalDataEdit', params: to.params }) },
            { path: 'site_info/site_global_data_edit', name: 'siteGlobalDataEdit', component: load('siteInfo/SiteData/SiteGlobalInfoEditComponent'), meta: {title: 'Edit Global Info', permissions: [['show', 'site_data']]}},
            { path: 'site_info/site_global_ka_edit', redirect: to => ({ name: 'siteGlobalDataEdit', params: to.params }) },
            { path: 'site_info/site_global_ru_edit', redirect: to => ({ name: 'siteGlobalDataEdit', params: to.params }) },
            { path: 'site_info/site_global_us_edit', redirect: to => ({ name: 'siteGlobalDataEdit', params: to.params }) },

            { path: 'site_info/add_general_info', name: 'GlobalInfoAdd', component: load('siteInfo/GeneralInfo/GlobalInfoAddFormComponent'), meta: {title: 'Add General Info', permissions: [['show', 'site_data']]}},
            { path: 'site_info/edit_general_info/:id', name: 'GlobalInfoEdit', component: load('siteInfo/GeneralInfo/GlobalInfoEditFormComponent'), meta: {title: 'Edit General Info', permissions: [['show', 'site_data']]}},

            { path: 'coefficients', name: 'coefficients', component: load('siteInfo/Coefficients/CoefficientsListComponent'), meta: {title: 'Coefficients', permissions: [['show', 'coefficient']]}},
            { path: 'seo_dashboard', name: 'seoDashboard', component: load('seo/SeoDashboardPage'), meta: {title: 'SEO Dashboard', permissions: [['show', 'seo']]}},

            { path: 'films', name: 'filmsList', component: load('films/filmsListComponent'), meta: {title: 'Films', permissions: [['show', 'film']]}},
            { path: 'films/add', name: 'filmsAdd', component: load('films/filmsAddComponent'), meta: {title: 'Add Film', permissions: [['show', 'film']]}},
            { path: 'films/edit/:id', name: 'filmsEdit', component: load('films/filmsEditComponent'), meta: {title: 'Edit Film', permissions: [['show', 'film']]}},

            { path: 'mount_massive/edit/:id', name: 'mount_massive_edit', component: load('mountRoutes/mountMassiveEditComponent'), meta: {title: 'Edit Mountain Massif', permissions: [['show', 'mount_massive']]}},
            { path: 'mount_massive/add/', name: 'mount_massive_add', component: load('mountRoutes/mountMassiveAddComponent'), meta: {title: 'Add Mountain Massif', permissions: [['show', 'mount_massive']]}},

            { path: 'article/:article_category', name: 'articlelist', component: load('articles/articleListComponent'), meta: {title: 'Articles', permissions: [['show', 'article']]}},
            { path: 'article/edit/:id', name: 'articleEdit', component: load('articles/articleEditComponent'), meta: {title: 'Edit Article', permissions: [['show', 'article']]}},
            { path: 'article/add/:article_category', name: 'articleAdd', component: load('articles/articleAddComponent'), meta: {title: 'Add Article', permissions: [['show', 'article']]}},
            { path: 'spot_rock_image/options/:id', name: 'spotRockImageEditor', component: load('articles/spotRockImageEditorComponent'), meta: {title: 'Spot/Rock Image Editor', permissions: [['show', 'sector']]}},

            { path: 'region/edit/:id', name: 'region_edit', component: load('regions/RegionEditPageComponent'), meta: {title: 'Edit Region', permissions: [['show', 'region']]}},
            { path: 'region/add/', name: 'region_add', component: load('regions/RegionAddPageComponent'), meta: {title: 'Add Region', permissions: [['show', 'region']]}},

            // ice routes / sectors are managed as Ice & mix articles now (component files are gone)
            { path: 'ice_route/add', redirect: to => ({ name: 'articlelist', params: { ...to.params, article_category: 'ice' } }) },
            { path: 'ice_route/edit/:id', redirect: to => ({ name: 'articlelist', params: { locale: to.params.locale, article_category: 'ice' } }) },

            { path: 'ice_sector/add', redirect: to => ({ name: 'articlelist', params: { ...to.params, article_category: 'ice' } }) },
            { path: 'ice_sector/edit/:id', redirect: to => ({ name: 'articlelist', params: { locale: to.params.locale, article_category: 'ice' } }) },

            { path: 'routes_and_sectors', name: 'routeAndSectorList', component: load('routes_and_sectors/routeAndSectorListComponent'), meta: {title: 'Routes & Sectors', permissions: [['show', 'route']]}},

            { path: 'route/add/:category', name: 'routeAdd', component: load('routes_and_sectors/routes/routeAddComponent'), meta: {title: 'Add Route', permissions: [['show', 'route']]}},
            { path: 'route/edit/:id', name: 'routeEdit', component: load('routes_and_sectors/routes/routeEditComponent'), meta: {title: 'Edit Route', permissions: [['show', 'route']]}},
            { path: 'sector/add/:category', name: 'sectorAdd', component: load('routes_and_sectors/sectors/sectorAddComponent'), meta: {title: 'Add Sector', permissions: [['show', 'route']]}},
            { path: 'sector/edit/:id', name: 'sectorEdit', component: load('routes_and_sectors/sectors/sectorEditComponent'), props: true, meta: {title: 'Edit Sector', permissions: [['show', 'route']]}},
            { path: 'sector/:id/routes_drawing', name: 'sectorRoutesDrawing', component: load('routes_and_sectors/routes/sectorRouteDrawingsEditorComponent'), meta: {title: 'Sector Route Drawing', permissions: [['show', 'route']]}},

            { path: 'MTP/add', name: 'MTPAdd', component: load('routes_and_sectors/MTP/MTPAddComponent'), meta: {title: 'Add MTP', permissions: [['show', 'route'], ['show', 'mtp']]}},
            { path: 'MTP/edit/:id', name: 'MTPEdit', component: load('routes_and_sectors/MTP/MTPEditComponent'), meta: {title: 'Edit MTP', permissions: [['show', 'route'], ['show', 'mtp']]}},

            { path: 'sector_local_images', name: 'sectorLocalImagesList', component: load('sector_local_images/sectorLocalImagesListComponent'), meta: {title: 'Sector Local Images', permissions: [['show', 'sector_local_image']]}},
            { path: 'sector_local_images/add', name: 'sectorLocalImagesListAdd', component: load('sector_local_images/sectorLocalImageAddComponent'), meta: {title: 'Add Sector Local Image', permissions: [['show', 'sector_local_image']]}},
            { path: 'sector_local_images/edit/:id', name: 'sectorLocalImagesListEdit', component: load('sector_local_images/sectorLocalImageEditComponent'), meta: {title: 'Edit Sector Local Image', permissions: [['show', 'sector_local_image']]}},
            { path: 'sector_local_images/options/:id', name: 'sectorLocalImagesOptions', component: load('sector_local_images/sectorLocaleImageEditorComponent'), meta: {title: 'Sector Local Image Options', permissions: [['show', 'sector_local_image']]}},

            { path: 'local_bisnes', name: 'localBisnesList', component: load('local_bisnes/localBisnesListComponent'), meta: {title: 'Local Businesses', permissions: [['show', 'local_bisnes']]}},
            { path: 'local_bisnes/add', name: 'localBisnesAdd', component: load('local_bisnes/localBisnesAddComponent'), meta: {title: 'Add Local Business', permissions: [['show', 'local_bisnes']]}},
            { path: 'local_bisnes/edit/:id', name: 'localBisnesEdit', component: load('local_bisnes/localBisnesEditComponent'), meta: {title: 'Edit Local Business', permissions: [['show', 'local_bisnes']]}},

            // warehouses + "Stock alerts" section (?section=stock, product › show) — docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#low-stock
            { path: 'warehouses', name: 'warehousesList', component: load('warehouses/WarehousesListComponent'), meta: {title: 'Warehouses', permissions: [['show', 'warehouse'], ['show', 'product']]}},
            { path: 'warehouse/options/:id', name: 'warehouseOptions', component: load('warehouses/warehouseOptionsComponent'), meta: {title: 'Warehouse Options', permissions: [['show', 'warehouse']]}},

            { path: 'live_cameras', name: 'liveCamerasList', component: load('live_camera/LiveCamerasListComponent'), meta: {title: 'Live Cameras', permissions: [['show', 'live_camera']]}},

            { path: 'export_tips', name: 'exportTips', component: load('expoet/exportComponent'), meta: {title: 'Export Tips', permissions: [['show', 'export']]}},

            { path: 'event', name: 'eventList', component: load('event/eventsAndCompetitionsListComponent'), meta: {title: 'Events & Competitions', permissions: [['show', 'event']]}},
            { path: 'event/add', name: 'eventAdd', component: load('event/events/eventAddComponent'), meta: {title: 'Add Event', permissions: [['show', 'event']]}},
            { path: 'event/edit/:id', name: 'eventEdit', component: load('event/events/eventEditComponent'), meta: {title: 'Edit Event', permissions: [['show', 'event']]}},

            { path: 'competition/add', name: 'competitionAdd', component: load('event/competitions/competitionAddComponent'), meta: {title: 'Add Competition', permissions: [['show', 'event']]}},
            { path: 'competition/edit/:id', name: 'competitionEdit', component: load('event/competitions/competitionEditComponent'), meta: {title: 'Edit Competition', permissions: [['show', 'event']]}},

            { path: 'products_and_categories', name: 'productsList', component: load('products_and_categories/productsAndCatgoriesListComponent'), meta: {title: 'Products & Categories', permissions: [['show', 'product'], ['show', 'product_category'], ['show', 'product_option'], ['show', 'sale_code'], ['show', 'sale_campaign']]}},

            { path: 'product/edit/:id', name: 'productEdit', component: load('products_and_categories/products/productEditComponent'), meta: {title: 'Edit Product', permissions: [['show', 'product']]}},
            { path: 'product/add', name: 'productAdd', component: load('products_and_categories/products/productAddComponent'), meta: {title: 'Add Product', permissions: [['show', 'product']]}},

            // pick list + staff "Today" (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md, today_page.md)
            // stock alerts moved into the Warehouses page (old links keep working)
            { path: 'stock_alerts', redirect: to => ({ name: 'warehousesList', params: to.params, query: { ...to.query, section: 'stock' } }) },
            // pick list = All orders → "Pick list" section (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#pick-list)
            { path: 'pick_list', redirect: to => ({ name: 'allOrders', params: to.params, query: { ...to.query, section: 'pick' } }) },
            { path: 'today', name: 'todayPage', component: load('today/TodayPage'), meta: {title: 'Today', permissions: [['show', 'order'], ['show', 'gear_rental'], ['show', 'tour_reservation'], ['show', 'tour_guide'], ['show', 'product']]}},
            // brands are a tab of Products & categories (the brands page file is gone)
            { path: 'product_brands', redirect: to => ({ name: 'productsList', params: to.params }) },
            { path: 'product_option_control/:id', name: 'productOptionsControl', component: load('products_and_categories/product_options/productOptionControlPageComponent'), meta: {title: 'Product Options', permissions: [['show', 'product_option']]}},

            { path: 'productCategory/edit/:id', name: 'productCategoryEdit', component: load('products_and_categories/categories/productCategoryEditComponent'), meta: {title: 'Edit Product Category', permissions: [['show', 'product_category']]}},
            { path: 'productCategory/add/', name: 'productCategoryAdd', component: load('products_and_categories/categories/productCategoryAddComponent'), meta: {title: 'Add Product Category', permissions: [['show', 'product_category']]}},

            { path: 'guide_page', name: 'guidePage', component: load('tour/guide/GuidePageComponent'), meta: {title: 'Guide Page', permissions: [['show', 'tour_guide']]}},
            // merged into the Guide page (tab 2 = full history); old guide mail links land here
            { path: 'user_tours_reservations_list', redirect: to => ({ name: 'guidePage', params: to.params, query: { ...to.query, tab: 2 } }) },
            // trip tools: trip sheet, days off, fee statement, guest requests, reviews (docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md)
            { path: 'tour_trip_tools', name: 'tourTripTools', component: load('tour/trip/TourTripToolsPage'), meta: {title: 'Trip Tools', permissions: [['show', 'tour_guide'], ['show', 'tour_reservation']]}},
            // orphan "My tours" page (no permission, linked nowhere) → the Guide page lists my tours
            { path: 'user_tours_list', redirect: to => ({ name: 'guidePage', params: to.params }) },

            { path: 'all_tours_list', name: 'allToursList', component: load('tour/list/for_admin/AllToursListPage'), meta: {title: 'All Tours', permissions: [['show', 'tour'], ['show', 'tour_category']]}},
            // gear rental (admin): rentals, gear, rental warehouses — docs/FUNCTIONS_DOCS/shop/gear_rental.md
            { path: 'gear_rental', name: 'gearRental', component: load('gear_rental/GearRentalPage'), meta: {title: 'Gear Rental', permissions: [['show', 'gear_rental']]}},
            { path: 'all_tours_reservations_list', name: 'allToursReservations', component: load('tour/list/for_admin/AllToursReservationsPage'), meta: {title: 'All Tour Reservations', permissions: [['show', 'tour_reservation']]}},

            { path: 'tour/edit/:id', name: 'tourEdit', component: load('tour/forms/EditTourPage'), meta: {title: 'Edit Tour', permissions: [['show', 'tour']]}},
            { path: 'tour/add', name: 'tourAdd', component: load('tour/forms/AddTourPage'), meta: {title: 'Add Tour', permissions: [['show', 'tour']]}},

            // the store slider is a tab of Head slider images (StoreSlidesPage no longer exists)
            { path: 'stor_slides_list', redirect: to => ({ name: 'head_sliders_images', params: to.params }) },

            // old pages, now tabs of the Users page (docs/FUNCTIONS_DOCS/user/users_dashboard.md)
            { path: 'non_registered_commenter_list', redirect: to => ({ name: 'usersList', params: to.params, query: { view: 'commenters' } }) },

            { path: 'services_list', name: 'servicesList', component: load('services/servicesListComponent'), meta: {title: 'Services', permissions: [['show', 'services']]}},
            { path: 'service/edit/:id', name: 'serviceEdit', component: load('services/serviceEditComponent'), meta: {title: 'Edit Service', permissions: [['show', 'services']]}},
            { path: 'service/add/', name: 'serviceAdd', component: load('services/serviceAddComponent'), meta: {title: 'Add Service', permissions: [['show', 'services']]}},

            { path: 'multimedia', name: 'multimedia', component: load('database_&_multimedia/DatabasePage'), meta: {title: 'Database & Multimedia', permissions: [['show', 'database'], ['show', 'export']]}},

            { path: 'notification_analytics', redirect: to => ({ name: 'usersList', params: to.params, query: { view: 'notifications' } }) },

            { path: 'mail', name: 'mailPage', component: load('notifications/MailPageComponent'), meta: {title: 'Mail', permissions: [['show', 'mail']]}},
            { path: 'seasonal_campaigns', name: 'seasonalCampaigns', component: load('notifications/SeasonalCampaignsPage'), meta: {title: 'Seasonal campaigns', permissions: [['show', 'seasonal_campaign']]}},

            { path: 'trainings', name: 'trainingsList', component: load('trainings/TrainingsListComponent'), meta: {title: 'Trainings', permissions: [['show', 'training']]}},
            { path: 'training/add', name: 'trainingAdd', component: load('trainings/TrainingAddComponent'), meta: {title: 'Add Training', permissions: [['add', 'training']]}},
            { path: 'training/edit/:id', name: 'trainingEdit', component: load('trainings/TrainingEditComponent'), meta: {title: 'Edit Training', permissions: [['edit', 'training']]}},

            { path: 'training_plans', name: 'trainingPlansList', component: load('trainings/TrainingPlansListComponent'), meta: {title: 'Training Plans', permissions: [['show', 'training_plan']]}},
            { path: 'training_plan/add', name: 'trainingPlanAdd', component: load('trainings/TrainingPlanAddComponent'), meta: {title: 'Add Training Plan', permissions: [['add', 'training_plan']]}},
            { path: 'training_plan/edit/:id', name: 'trainingPlanEdit', component: load('trainings/TrainingPlanEditComponent'), meta: {title: 'Edit Training Plan', permissions: [['edit', 'training_plan']]}},

            { path: 'training_categories', name: 'trainingCategoriesList', component: load('trainings/TrainingCategoryGroupsListComponent'), meta: {title: 'Training Price Categories', permissions: [['show', 'training_category']]}},
            { path: 'training_category/add', name: 'trainingCategoryAdd', component: load('trainings/TrainingCategoryGroupFormComponent'), meta: {title: 'Add Price Category', permissions: [['add', 'training_category']]}},
            { path: 'training_category/edit/:id', name: 'trainingCategoryEdit', component: load('trainings/TrainingCategoryGroupFormComponent'), meta: {title: 'Edit Price Category', permissions: [['edit', 'training_category']]}},
            { path: 'training_payments', name: 'trainingPaymentsList', component: load('trainings/TrainingPaymentsListComponent'), meta: {title: 'Training Payments', permissions: [['show', 'training_payment']]}},

            { path: 'partner_organizations', name: 'partnerOrganizationList', component: load('partner_organizations/partnerOrganizationListComponent'), meta: {title: 'Partner Organizations', permissions: [['show', 'partner_organization']]}},
            { path: 'partner_organization/add', name: 'partnerOrganizationAdd', component: load('partner_organizations/organizationAddComponent'), meta: {title: 'Add Partner Organization', permissions: [['add', 'partner_organization']]}},
            { path: 'partner_organization/edit/:id', name: 'partnerOrganizationEdit', component: load('partner_organizations/organizationEditComponent'), meta: {title: 'Edit Partner Organization', permissions: [['edit', 'partner_organization']]}},
            { path: 'partner_organization_member/add', name: 'partnerOrganizationMemberAdd', component: load('partner_organizations/memberAddComponent'), meta: {title: 'Add Organization Member', permissions: [['add', 'partner_organization']]}},
            { path: 'partner_organization_member/edit/:id', name: 'partnerOrganizationMemberEdit', component: load('partner_organizations/memberEditComponent'), meta: {title: 'Edit Organization Member', permissions: [['edit', 'partner_organization']]}},

            { path: 'summits', name: 'summitList', component: load('summits/SummitListPage'), meta: {title: 'Summits', permissions: [['show', 'summit']]}},
            { path: 'summits/add', name: 'summitAdd', component: load('summits/SummitAddPage'), meta: {title: 'Add Summit', permissions: [['show', 'summit']]}},
            { path: 'summits/edit/:id', name: 'summitEdit', component: load('summits/SummitEditPage'), meta: {title: 'Edit Summit', permissions: [['show', 'summit']]}},
            // My ascents: routes (tab 1) / multi-pitch (2) / summits (3); Ascents (admin): routes (1) / multi-pitch (2)
            { path: 'my_route_ascents', name: 'myRouteAscents', component: load('myAscents/MyAscentsPage'), meta: {title: 'My Ascents'}},
            { path: 'my_mtp_ascents', name: 'myMtpAscents', redirect: to => ({ name: 'myRouteAscents', params: to.params, query: { ...to.query, tab: 2 } }) },
            // Strava's callback comes back here with ?strava=
            { path: 'my_ascents', name: 'myAscents', redirect: to => ({ name: 'myRouteAscents', params: to.params, query: { ...to.query, tab: 3 } }) },
            { path: 'route_ascents', name: 'routeAscents', component: load('routes_and_sectors/AscentsAdminPage'), meta: {title: 'Ascents', permissions: [['show', 'route'], ['show', 'mtp']]}},
            { path: 'mtp_ascents', name: 'mtpAscents', redirect: to => ({ name: 'routeAscents', params: to.params, query: { ...to.query, tab: 2 } }) },
            { path: 'my_donations', name: 'myDonations', component: load('donations/MyDonationsPageComponent'), meta: {title: 'My Donations'}},
            { path: 'my_trainings', name: 'myTrainings', component: load('MyTrainingsPageComponent'), meta: {title: 'My Trainings'}},
            { path: 'my_organization', name: 'myOrganization', component: load('MyOrganizationPageComponent'), meta: {title: 'My Organization'}},

            { path: 'banned', name: 'banned', component: BannedPage, meta: { title: 'Account Suspended' } },

            { path: 'terms_of_use', name: 'user_terms', component: load('TermsOfUsePage'), meta: { title: 'Terms of Use' } },
            { path: 'privacy_policy', name: 'user_privacy', component: load('TermsOfUsePage'), props: { doc: 'privacy_policy' }, meta: { title: 'Privacy Policy' } },
            { path: 'donation_terms', name: 'user_donation_terms', component: load('TermsOfUsePage'), props: { doc: 'donation_terms_of_use' }, meta: { title: 'Donation Terms' } },
            { path: 'delete-account', name: 'delete_account', component: load('DeleteAccountPage'), meta: { title: 'Delete Account' } },

            { path: 'login', name: 'login', component: login, meta: {title: 'Login'}},
            { path: 'register', name: 'register', component: register ,meta: {title: 'Register'}},
            { path: 'forget_pass', name: 'forget_pass', component: forget_pass ,meta: {title: 'Forgot Password'}},
            { path: 'reset-password/:token/:user_id', name: 'reset_pass', component: reset_pass ,meta: {title: 'Reset Password'}},
            { path: 'create_password/:email', name: 'create_pass', component: create_password ,meta: {title: 'Create Password'}},
            { path: 'login/:provaider/callback', name: 'callback', component: callback_password ,meta: {title: 'Signing In'}},
            { path: 'email/verify/:user_id/:hash', name: 'verify', component: verify ,meta: {title: 'Verify Email'}},
            // logged in but e-mail not verified — the guard in app.js sends every panel route here
            { path: 'verify_email', name: 'verify_required', component: load('VerifyRequiredPage'), meta: {title: 'Verify Your Email'}},
            // logged in but younger than 13 — the guard in app.js sends every panel route here
            { path: 'age_restricted', name: 'age_restricted', component: load('AgeRestrictedPage'), meta: {title: 'Age Restriction'}},

            { path: "404",    name: "not-found",    component: NotFound, meta: { title: 'Not Found' } },
            { path: "403",    name: "forbidden",    component: NotFound, meta: { title: 'Forbidden' } },
            { path: "500",    name: "server-error", component: NotFound, meta: { title: 'Server Error' } },
        ],
    },
    { path: '/:pathMatch(.*)*', component: NotFound, beforeEnter: () => { window.location.replace((/^\/ka(\/|$)/.test(window.location.pathname) ? '/ka' : '') + '/404'); return false; } },
];

const router = createRouter({
    routes,
    history: createWebHistory(),
    scrollBehavior(to, from, savedPosition) {
        return { top: 0 };
    }
});

export default router;
