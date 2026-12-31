<?php

namespace Tests\Feature;

use Tests\TestCase;

/** An address of a deleted / unknown record answers 404 (or an empty list), never a 500. */
class MissingRecordTest extends TestCase
{
    public function test_unknown_records_answer_404(): void
    {
        $id = 99999999;
        foreach ([
            "get_sector/get_sector_images/$id", "get_sector/get_sector_data_for_model/$id",
            "get_sector/get_sector_local_images/get_sector_local_img_for_modal/$id",
            "get_route/get_route_for_modal/$id", "get_route/get_routes_quantity/$id", "get_mtp/get_mtp_for_modal/$id",
            "get_product/get_brand/get_brand/$id", "get_product/get_product_option/get_activ_product_options/$id",
            "get_tour/get_similar_tours/us/$id", "get_service/get_service_images/$id",
            'get_service/get_local_service_in_page/us/no-such-service', 'get_films/get_film/us/no-such-film',
        ] as $path) {
            $this->assertSame(404, $this->getJson('/api/' . $path)->status(), $path);
        }
    }

    public function test_lists_of_nothing_are_empty(): void
    {
        $this->getJson('/api/get_mount_route/get_filtred_mount_routes/us/99999999/1')->assertOk()->assertExactJson([]);
        $this->getJson('/api/get_route/get_routes_by_category_array')->assertOk()->assertExactJson([]);
    }
}
