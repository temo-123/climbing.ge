<template>
    <div class="container-fluid">

        <div class="container">
            <div class="row">
                <div class="col-4 col-sm-4 col-md-3 gallery_images" v-for="image in db_images" :key="image.id" @click="open_image(image)">
                    <site-img v-if="image.title != null" :src="path + image.image" :alt="image.title" :img_class="'gallery_img'"/>
                    <site-img v-else :src="path + image.image" :alt="$t('global.gallery_image_alt')" :img_class="'gallery_img'"/>
                </div>
            </div>
        </div>

        <div class="open_img" v-if="open_img" >
            <div class="close_bottom">
                <span @click="close_image()">X</span>
            </div>

            <!-- the photo in its own watermark box (same centring as before) -->
            <span class="gallery_big_box cg-wm" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); display: block; line-height: 0;">
                <img loading="lazy" decoding="async" :src="path + active_img.image"
                     :alt="active_img.title != null ? active_img.title : $t('global.gallery_image_alt')"
                     style="display: block; max-width: 96vw; max-height: 80vh;"/>
            </span>

            <div class="image_moving">
                <div class="previes_img_bottom"  @click="previes_image()">
                    <i class="fa fa-chevron-left" aria-hidden="true"></i>
                </div>

                <div class="next_img_bottom"  @click="next_image()">
                    <i class="fa fa-chevron-right" aria-hidden="true"></i>
                </div>
            </div>
            
            <div class="open_article_button" v-if="active_img.article">
                <span v-if="active_img.article.category == 'mount_route'" >
                    <router-link :to="'mountaineering/' + active_img.article.url_title">
                        <span @click="close_image()">
                            {{ $t('global.open_article_btn') }}
                        </span>
                    </router-link>
                </span>
                <span v-else>
                    <router-link :to="active_img.article.category + '/' + active_img.article.url_title">
                        <span @click="close_image()">
                            {{ $t('global.open_article_btn') }}
                        </span>
                    </router-link>
                </span>
            </div>

        </div>

    </div>
  </template>
  
  <script>
    export default {
      // components: {
      //   'gallery': VueGallery
      // },
      props:[
          'images_prop',
          'image_path_prop'
      ],
      data: function () {
        return {
          path: '',
          db_images: [],
          active_img: [],
          active_index: 0,
          open_img: false
        };
      },
      mounted() {
          this.path = this.image_path_prop
          this.db_images = this.images_prop
      },
    watch: {
      '$route' (to, from) {
          this.path = this.image_path_prop
          this.db_images = this.images_prop
      },
      images_prop: function(newVal, oldVal){
          this.path = this.image_path_prop
          this.db_images = this.images_prop
      },
      image_path_prop: function(newVal, oldVal){
          this.path = this.image_path_prop
          this.db_images = this.images_prop
      },
    },
      beforeUnmount() {
          document.removeEventListener('keydown', this.on_key)
          if (this.open_img) document.body.classList.remove('body_hiden')
      },
      methods: {
          open_image(db_img){
              this.active_img = db_img
              this.active_index = this.db_images.indexOf(db_img) // set the index of the active image
              this.open_img = true
              
              document.body.classList.add('body_hiden') // off page scroling

              this.add_image_keybord_actions()
          },
          add_image_keybord_actions(){
              // one listener while the viewer is open, removed with it
              document.removeEventListener('keydown', this.on_key)
              document.addEventListener('keydown', this.on_key)
          },
          on_key(evt){
              if (evt.key === 'Escape') this.close_image()
              else if (evt.key === 'ArrowLeft') this.previes_image()
              else if (evt.key === 'ArrowRight') this.next_image()
          },
          close_image(){
            this.active_img = []
            this.open_img = false
            document.removeEventListener('keydown', this.on_key)
  
            document.body.classList.remove('body_hiden') // on page scroling
          },
          previes_image() {
            if (this.active_index === 0) {
              this.active_index = this.db_images.length - 1;
            } else {
              this.active_index--;
            }
            this.active_img = this.db_images[this.active_index];

            this.add_image_keybord_actions()
          },
          next_image() {
            if (this.active_index === this.db_images.length - 1) {
              this.active_index = 0;
            } else {
              this.active_index++;
            }
            this.active_img = this.db_images[this.active_index];
            
            this.add_image_keybord_actions()
          },
      },
    }
  </script>
  
  <style scoped>
    .close_bottom{
      float: right;
      cursor: pointer; 
      color: #b3b2b2d9;
      font-size: 2.5em;
      margin-right: 0.4em;
      margin-top: 0.4em;
    }
    .open_article_button{
      color: #b3b2b2d9;
      font-size: 1.8em;
      position: fixed;
      left: 50%;
      bottom: 20px;
      transform: translate(-50%, -50%);
      margin: 0 auto;
    }
    .gallery_img{
      max-width: 100%;
    }
    .gallery_images{
      cursor: pointer;
      padding-top: 15px;
    }
    /* .image_moving{
    
    } */
    .previes_img_bottom{
      float: left;
    }
    .next_img_bottom{
      float: right;
    }
    .open_img{
      position: fixed;
      top: 0;
      right: 0;
      bottom: 0;
      left: 0;
      z-index: 1050;
      background: #000000d9;
  
      transition: opacity .15s linear;
  }

  .gallery_big_img {
    position: fixed;
    top: 50%;
    left: 50%;

    transform: translate(-50%, -50%);
    width: 90%;
    max-width: 90%;
    max-height: 90%;
    display: block;
  }

  .image_moving {
      position: absolute;
      top: 50%;
      left: 0;
      right: 0;
      transform: translateY(-50%);
      display: flex;
      justify-content: space-between;
      width: 100%;
      z-index: 1;
  }

  .previes_img_bottom, .next_img_bottom {
      background-color: transparent;
      border: none;
      cursor: pointer;
      font-size: 3.5em;
      color: #b3b2b2d9;
  }

  .previes_img_bottom:hover, .next_img_bottom:hover {
      color: #ffffff;
  }
  </style>