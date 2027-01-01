# Live camera: images of the last 7 days

Article pages (`OutdoorComponent.vue`) show the camera attached to the article: the images of one day, and a slider with the last 7 days under them (opens on today). Days with images are bold.

Only published cameras with the source `ubia` or `upload`; without one the block is hidden. Code: `guide/items/live_camera/LiveCameraTimelineComponent.vue`, `Api/Guide/LiveCameraController` (`get_camera_for_article`, `get_camera_timeline`).

## Day without images

A banner takes the place of the images (same height, crossed-out camera icon):

| Case | Title | Button |
|---|---|---|
| a past day | No image for this day + the date | Show the latest image (date) |
| today | No image yet today + the date | Show the latest image (date) |
| none of the 7 days has one | No images in the last 7 days | none |

The button jumps to the newest day with images. Texts: `guide.live_camera.no_image_*`, `show_latest` (en + ka). Dates use our own month names (`guide.ice_weather.months`), because Chrome has no Georgian ones.
