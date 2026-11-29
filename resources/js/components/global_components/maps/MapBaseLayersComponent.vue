<template>
    <!-- OSM / Topo / Satellite switch for any <l-map> (docs/FUNCTIONS_DOCS/guide/map_geometry.md) -->
    <l-control-layers position="topright" :collapsed="true" />
    <l-tile-layer
        layer-type="base"
        :name="$t('global.map.layers.osm')"
        :visible="true"
        url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
        attribution="&copy; <a href='https://www.openstreetmap.org/copyright'>OpenStreetMap</a> contributors"
    />
    <l-tile-layer
        layer-type="base"
        :name="$t('global.map.layers.topo')"
        :visible="false"
        url="https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png"
        :options="{ maxZoom: 17 }"
        attribution="&copy; <a href='https://www.openstreetmap.org/copyright'>OpenStreetMap</a>, <a href='https://opentopomap.org'>OpenTopoMap</a> (CC-BY-SA)"
    />
    <l-tile-layer
        layer-type="base"
        :name="$t('global.map.layers.satellite')"
        :visible="false"
        url="https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}"
        attribution="Tiles &copy; Esri"
    />
</template>

<script>
    import { LControlLayers, LTileLayer } from '@vue-leaflet/vue-leaflet'

    export default {
        name: 'MapBaseLayersComponent',
        components: { LControlLayers, LTileLayer },
    }
</script>
