<template>
    <div class="h-recent-work services" id="services">
        <div class="container" v-if="techtips.length > 0">

            <h2 class='index_h2'>{{ $t('guide.title.tech tips') }}</h2>

            <div class="bar"><i class="fa fa-exclamation-triangle"></i></div>
            <h3 class='article_list_short_description'> {{this.$siteData.data.tech_tips_description}} </h3>

            <!-- category filter (docs/FUNCTIONS_DOCS/guide/tech_tip_categories.md) -->
            <div class="tip-filter" v-if="used_categories.length > 0" role="group" :aria-label="$t('guide.tech_tips.filter_label')">
                <button type="button" class="cg-chip tip-filter__chip" :class="{ 'cg-chip--accent': active_category === null }" :aria-pressed="active_category === null" @click="active_category = null">
                    {{ $t('guide.tech_tips.all_categories') }}
                </button>
                <button
                    v-for="cat in used_categories" :key="cat.id"
                    type="button" class="cg-chip tip-filter__chip"
                    :class="{ 'cg-chip--accent': active_category === cat.id }"
                    :aria-pressed="active_category === cat.id"
                    @click="active_category = cat.id"
                >
                    {{ category_name(cat) }}
                </button>
            </div>

            <card-slider :key="'tips-' + (active_category || 'all')" :items="filtered_techtips" item-key="global_data.id" :desktop="3" :mobile="1" :autoplay="5000" slide-class="tip-item">
                <template #default="{ item: tip }">
                    <div class="product-image" v-if="tip.global_data.new_flag">
                        <div class="discount-percent-badge discount_percent_badge_for_techtip discount-badge-fourty">{{ $t('global.ui.new_badge') }}</div>
                    </div>
                    <div class="thumbnail">
                        <router-link :to="'tech_tip/'+tip.global_data.url_title" class="info">
                            <site-img v-if="tip.global_data.image != null" :src="'/public/images/tech_tip_img/'+tip.global_data.image" :img_class="'img-responsive'" :alt='tip.locale_data.title'/>
                            <site-img v-else :src="'/public/images/site_img/image.png'" :img_class="'img-responsive'" :alt='tip.locale_data.title'/>
                        </router-link>
                        <div class="caption">
                            <div class="text-center" v-if="tip.global_data.tech_tip_category">
                                <span class="cg-chip cg-chip--accent tip-category">
                                    <i class="fa fa-tag" aria-hidden="true"></i>
                                    {{ category_name(tip.global_data.tech_tip_category) }}
                                </span>
                            </div>
                            <router-link :to="'tech_tip/'+tip.global_data.url_title" class="info">
                                <h3 class="text-center text-uppercase tip_title">{{ tip.locale_data.title }}</h3>
                            </router-link>
                            <!-- <hr> -->
                            <span class="text-center" v-html="tip.locale_data.short_description"></span>
                        </div>
                    </div>
                </template>
            </card-slider>
        </div>
    </div>
</template>

<script>
    export default {
        data() {
            return {
                techtips: [],
                // tip_num: 0
                active_category: null,
            }
        },
        computed: {
            // categories that have at least one tip in the loaded list, in admin sort order
            used_categories() {
                const by_id = {}
                this.techtips.forEach(tip => {
                    const cat = tip.global_data.tech_tip_category
                    if (cat && !by_id[cat.id]) by_id[cat.id] = cat
                })
                return Object.values(by_id).sort((a, b) => (a.sort_num - b.sort_num) || (a.id - b.id))
            },
            filtered_techtips() {
                if (this.active_category === null) return this.techtips
                return this.techtips.filter(tip => tip.global_data.tech_tip_category_id === this.active_category)
            },
        },
        mounted() {
            this.get_techtips()
        },
        methods: {
            category_name(cat) {
                return (this.$i18n.locale === 'ka' ? cat.ka_name : cat.us_name) || cat.us_name
            },
            get_techtips(){
                axios
                .get('/get_article/get_locale_articles/tech_tip/'+localStorage.getItem('lang'))
                .then(response => {
                    // this.techtips = response.data
                    this.techtips = response.data
                })
                .catch(error =>{
                })
            },
        }
    };
</script>

<style scoped>
.tip_title{
    margin: 10px;
    color: #2d2c2c;
    transition: 0.5s;
}
.tip_title:hover{
    color: #7c7cfd;
    transition: 0.5s;
}

@media (max-width: 990px){
    .thumbnail{
        /* height: 18em;
        max-height: 22em; */
        margin-top: 20px;
    }
    .thumbnail p{
        font-size: 80%;
    }
}

@media (max-width: 375px){
    .thumbnail{
        /* height: 9em;
        max-height: 22em; */
        margin-top: 16px;
    }
    .thumbnail p{
        font-size: 80%;
    }
}
.tip{
    width: 25%;
    height: auto;
    margin: 2%;
}
/* .caption h3{
    margin: 0;
} */
.caption p{
    text-align: center;
}
/* .tips_list{
    max-height: 100%; 
    overflow: hidden;
}
.tips{
    display: flex;
} */
.thumbnail {
    border-radius: 8px;
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.thumbnail:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 16px rgba(0,0,0,0.2);
}

.tip-filter {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: .5rem;
    margin: 0 0 1.25rem;
}
.tip-filter__chip {
    cursor: pointer;
    transition: background .2s ease, color .2s ease;
}
.tip-filter__chip:hover,
.tip-filter__chip:focus-visible {
    border-color: var(--cg-accent);
}
.tip-category {
    margin-top: 10px;
}

.discount_percent_badge_for_techtip {
    margin: 5px 20px 0 0;
}
</style>