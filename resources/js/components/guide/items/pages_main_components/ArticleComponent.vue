<template>
    <div>
        <div class="row">
            <div class="col-sm-8 blog-header">
                <div class="article-title-row">
                    <h1 class="blog-title">
                        {{ this.article_prop.locale_data.title  }}
                        <favoriteHeart variant="inline" :article_id="article_prop.global_data.id" :category="article_prop.global_data.category" />
                    </h1>
                    <share-button
                        :title="this.article_prop.locale_data.title"
                        :text="this.article_prop.locale_data.short_description"
                        content-type="article"
                        :item-id="this.article_prop.global_data.id"
                    />
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-sm-8 blog-header">
                <breadcrumb :title="article_prop.locale_data.title" />

                <directionsButton :parking="article_prop.global_data.parking" />

                <p v-if="this.article_prop.global_data.created_at" class="blog-post-meta">{{ $t('guide.article.created_label') }}: {{ $formatDate(this.article_prop.global_data.created_at) }}</p>
                <p v-if="this.article_prop.global_data.updated_at && this.article_prop.global_data.updated_at !== this.article_prop.global_data.created_at" class="blog-post-meta">{{ $t('guide.article.updated_label') }}: {{ $formatDate(this.article_prop.global_data.updated_at) }}</p>
            </div>
        </div>

        <div class="row">
            <div class="col-sm-8 blog-main">
           
                <articleTextBlocks :article_prop="this.article_prop"/>

                <mobileScene
                    :variant="mobile_variant"
                    :title="article_prop.locale_data.title"
                    target="comments"
                    :button="$t('guide.mobile_scene.comments')"
                />
                
                <galleryComponent
                    :images_prop="this.article_prop.gallery_images"
                />

                <commentForm
                    :article_id="this.article_prop.global_data.id"
                    ref="comments"
                />
            </div>

            <articleRightMenu />

        </div>

        <SimilarArticles 
            :article_id="this.article_prop.global_data.id" 
            :article_category="this.article_prop.global_data.category" 
            :route="this.article_prop.global_data.category + '/'"
            :img_dir="this.article_prop.global_data.category"

            ref="similar_articles"
        />

    </div> 
</template>

<script>
    import mobileScene from '../MobileSceneComponent.vue'
    import favoriteHeart from '../FavoriteHeartComponent.vue'
    import directionsButton from '../DirectionsButtonComponent.vue'
    import commentForm from '../comments/CommentFormComponent'
    import galleryComponent from '../galleries/GalleryComponent'
    import articleRightMenu from '../navbars/RightMenuComponent'
    import SimilarArticles from '../SimilarArticlesComponent'
    import breadcrumb from '../BreadcrumbComponent.vue'
    import articleTextBlocks from '../article/ArticleTextBlocksComponent'

    export default {
        props: [
            'article_prop',
        ],
        computed: {
            // same choice as the desktop side scene (RightMenuComponent.sideScene)
            mobile_variant() {
                return { indoor: 'indoor', tech_tip: 'safety', other: 'slackline', special: 'bolter' }[this.article_prop.global_data.category] || null;
            },
        },
        components: {
            mobileScene,
            favoriteHeart,
            directionsButton,
            commentForm,
            galleryComponent,
            articleRightMenu,
            SimilarArticles,
            breadcrumb,
            articleTextBlocks,
        },
        data: function () {
            return {
                // article_global_data: [],
            }
        },
        mounted() {
            //
        },
        watch: {
            '$route' (to, from) {
                //
            },
            'article_prop.global_data.id': {
                immediate: true,
                handler() {
                    this.trackContentView()
                }
            }
        },
        methods: {
            trackContentView() {
                if (!this.$gtag || !this.article_prop?.global_data?.id) return
                this.$gtag.event('select_content', {
                    content_type: 'article',
                    item_id: String(this.article_prop.global_data.id),
                    event_category: this.article_prop.global_data.category,
                })
            },
            update_similar_articles_component(id){
                this.$refs.similar_articles.update(id)
                this.$refs.route_quan_diogram.update(id)
                this.$refs.routes_tab.update(id)
                this.$refs.comments.update(id)
            }
        }
    }
</script>

<style scoped>
.article-title-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
}
</style>