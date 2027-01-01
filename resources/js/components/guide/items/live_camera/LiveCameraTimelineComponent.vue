<template>
    <div class="live-camera-timeline" id="live-camera" v-if="camera">
        <h2>{{ camera.name || $t('guide.live_camera.title') }}</h2>

        <div v-if="loading">{{ $t('guide.live_camera.loading') }}</div>

        <template v-else-if="timeline_days.length">
            <div class="timeline-images">
                <img loading="lazy" decoding="async"
                    v-for="img in selected_images"
                    :key="img.image_url"
                    :src="img.image_url"
                    class="timeline-image"
                />
                <!-- a day without images: say so, and lead to the newest image -->
                <div v-if="selected_images.length === 0" class="timeline-empty" role="status">
                    <svg viewBox="0 0 64 64" aria-hidden="true">
                        <path d="M8 20h11l5-8h16l5 8h11a3 3 0 0 1 3 3v27a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V23a3 3 0 0 1 3-3z" />
                        <circle cx="32" cy="36" r="10" />
                        <path class="halo" d="M8 58 56 6" /><path d="M8 58 56 6" />
                    </svg>
                    <strong>{{ $t('guide.live_camera.' + empty_key, { n: timeline_days.length }) }}</strong>
                    <span v-if="empty_key !== 'no_image_all'" class="timeline-empty__date">{{ date_label(timeline_days[selected_index].date) }}</span>
                    <p>{{ $t('guide.live_camera.' + empty_key + '_text') }}</p>
                    <button v-if="latest_index !== -1" type="button" class="btn btn-primary" @click="selected_index = latest_index">
                        {{ $t('guide.live_camera.show_latest', { date: date_label(timeline_days[latest_index].date) }) }}
                    </button>
                </div>
            </div>

            <div class="timeline-track-wrap">
                <input
                    type="range"
                    class="timeline-range"
                    min="0"
                    :max="timeline_days.length - 1"
                    v-model.number="selected_index"
                />
                <div class="timeline-ticks">
                    <span
                        v-for="(day, index) in timeline_days"
                        :key="day.date"
                        class="timeline-tick"
                        :class="{ 'has-images': day.images.length > 0, active: index === selected_index }"
                        @click="selected_index = index"
                    >
                        {{ day_label(day, index) }}
                    </span>
                </div>
            </div>
        </template>
    </div>
</template>

<script>
    export default {
        props: [
            'article_id',
        ],
        data() {
            return {
                camera: null,
                timeline_days: [],
                selected_index: 0,
                loading: false,
            }
        },
        computed: {
            selected_images() {
                return this.timeline_days[this.selected_index]?.images || []
            },
            // newest day with images, -1 = none
            latest_index() {
                return this.timeline_days.map(day => day.images.length > 0).lastIndexOf(true)
            },
            empty_key() {
                if (this.latest_index === -1) return 'no_image_all'
                return this.selected_index === this.timeline_days.length - 1 ? 'no_image_today' : 'no_image_day'
            },
        },
        watch: {
            article_id() {
                this.load()
            },
        },
        mounted() {
            this.load()
        },
        methods: {
            load() {
                this.camera = null
                this.timeline_days = []

                if (!this.article_id) return

                axios
                .get('/get_live_camera/get_camera_for_article/' + this.article_id)
                .then(response => {
                    // Guard on `.id` specifically, not just truthiness — a "no
                    // camera" response can still be a truthy empty object.
                    if (!response.data || !response.data.id) return

                    this.camera = response.data
                    this.loading = true

                    return axios.get('/get_live_camera/get_camera_timeline/' + this.camera.id + '?days=7')
                })
                .then(response => {
                    if (!response) return

                    this.timeline_days = response.data.days
                    this.selected_index = this.timeline_days.length - 1
                })
                .catch(error => console.log(error))
                .finally(() => (this.loading = false))
            },
            day_label(day, index) {
                if (index === this.timeline_days.length - 1) return this.$t('guide.live_camera.today')
                return this.date_label(day.date)
            },
            // short "18 Sep": seven full dates can't fit in one row.
            // Own month names: Chrome has no Georgian dates, 'ka-GE' comes out in English there
            date_label(date) {
                const [, month, day] = date.split('-').map(Number)
                return day + ' ' + this.$t('guide.ice_weather.months').split(',')[month - 1]
            },
        },
    }
</script>

<style scoped>
    .live-camera-timeline {
        margin: 30px 0;
    }
    .timeline-images {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 10px;
        margin-bottom: 15px;
        width: 100%;
    }
    .timeline-image {
        width: 100%;
        height: 420px;
        border-radius: 6px;
        object-fit: cover;
    }
    .timeline-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: .35rem;
        min-height: 420px;
        padding: 1.25rem;
        border: 2px dashed var(--cg-line);
        border-radius: 6px;
        background: var(--cg-chalk);
        color: var(--cg-ink-2);
        text-align: center;
    }
    .timeline-empty svg {
        width: 4.5rem;
        height: 4.5rem;
        margin-bottom: .4rem;
        fill: none;
        stroke: var(--cg-stone);
        stroke-width: 3;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .timeline-empty svg .halo {
        stroke: var(--cg-chalk);
        stroke-width: 9;
    }
    .timeline-empty strong {
        color: var(--cg-ink);
        font-size: 1.25rem;
        line-height: 1.3;
    }
    .timeline-empty__date {
        font-weight: 600;
    }
    .timeline-empty p {
        max-width: 30rem;
        margin: 0;
    }
    .timeline-empty .btn {
        margin-top: .7rem;
    }
    .timeline-track-wrap {
        width: 100%;
    }
    .timeline-range {
        width: 100%;
    }
    .timeline-ticks {
        display: flex;
        justify-content: space-between;
        font-size: 11px;
        color: var(--cg-muted);
    }
    .timeline-tick {
        cursor: pointer;
        padding: 2px 4px;
        white-space: nowrap;
    }
    .timeline-tick.has-images {
        color: var(--cg-ink-2);
        font-weight: 600;
    }
    .timeline-tick.active {
        color: var(--cg-accent);
        text-decoration: underline;
    }

    @media (max-width: 576px) {
        .timeline-image {
            height: 240px;
        }
        .timeline-empty {
            min-height: 240px;
        }
        .timeline-tick {
            flex: 1 1 0;
            min-width: 0;
            padding: 2px 1px;
            font-size: 10px;
            white-space: normal;
            text-align: center;
        }
    }
</style>
