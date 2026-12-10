<template>
    <main role="main" class="container">
        <div class="container">
            <section class="cg-page-head cg-page-head--list cg-art-notebook">
                <span class="cg-page-head__icon"><i class="fa fa-newspaper-o" aria-hidden="true"></i></span>
                <div class="cg-page-head__text">
                    <h1>{{ $t('blog.title.index_title')}}</h1>
                </div>
            </section><bigPost :items="items" />

            <button v-if="hasMorePages" @click="loadNextPage" class="show-older-button" :disabled="loadingMore">
                {{ $t('blog.pagination_button.show_older_articles') }}
            </button>

            <div v-if="loadingMore" class="loading-more">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">{{ $t('blog.loading.loading') }}</span>
                </div>
                {{ $t('blog.loading.loading') }}
            </div>
        </div>

        <PostModal :show="showModal" :post="selectedPost" @close="closeModal" @view-full-post="handleViewFullPost" />

        <metaData
            :title="$t('blog.title.index_title')"
            :description="$siteData.data.guid_short_description || $t('blog.meta.index_description')"
            :image="'/public/images/meta_img/outdoor.jpg'"
        />
    </main>
</template>

<script>
  import bigPost from '../items/cards/BigPostCardComponent.vue'
  import PostModal from '../items/Modals/PostModal.vue'
  import metaData from '../items/MetaDataComponent'

  export default {
    components: {
      metaData,
      PostModal,
      bigPost
    },
    data() {
      return {
        items: [],
        loading: true,
        showModal: false,
        selectedPost: {},
        currentPage: 1,
        totalPages: 1,
        perPage: 5,
        loadingMore: false,
        hasMorePages: true
      }
    },
    watch: {
        '$route' (to, from) {
            this.get_all_posts_and_news_for_blog()

            window.scrollTo(0,0)
        }
    },
    mounted() {
      this.get_all_posts_and_news_for_blog()
    },
    methods: {
      get_all_posts_and_news_for_blog(page = 1, append = false) {
        if (append) {
          this.loadingMore = true
        }
        
        const lang = localStorage.getItem('lang') === 'us' ? 'en' : (localStorage.getItem('lang') || 'en')
        axios
        .get(`/get_post/get_all_posts_and_news_for_blog/${lang}`, {
          params: {
            page: page,
            per_page: this.perPage
          }
        })
        .then(response => {
          if (append) {
            this.items = [...this.items, ...response.data.data]
          } else {
            this.items = response.data.data
          }
          this.currentPage = response.data.current_page
          this.totalPages = response.data.last_page
          this.hasMorePages = this.currentPage < this.totalPages
        })
        .catch(error => {
          console.error('Error fetching posts and news:', error)
        })
        .finally(() => {
          this.loading = false
          this.loadingMore = false
        })
      },
      loadNextPage() {
        if (this.hasMorePages && !this.loadingMore) {
          this.loadingMore = true
          this.get_all_posts_and_news_for_blog(this.currentPage + 1, true)
        }
      },
      openModal(post) {
        this.selectedPost = post
        this.showModal = true
      },
      closeModal() {
        this.showModal = false
        this.selectedPost = {}
      },
      viewFullPost(postId) {
        this.$router.push(`/get_blog/post/${postId}`)
      },
      handleViewFullPost(postId) {
        this.viewFullPost(postId)
      }
    }
  }

</script>

<style scoped>
.loading-more {
  text-align: center;
  padding: 20px;
  font-size: 16px;
  color: var(--cg-stone);
}

.show-older-button {
  display: block;
  margin: 20px auto;
  padding: 10px 20px;
  background-color: var(--cg-accent);
  color: white;
  border: none;
  border-radius: 5px;
  cursor: pointer;
  font-size: 16px;
}

.show-older-button:disabled {
  background-color: #ccc;
  cursor: not-allowed;
}

.spinner-border {
  width: 1rem;
  height: 1rem;
  border-width: 0.2em;
  margin-right: 10px;
}
</style>

