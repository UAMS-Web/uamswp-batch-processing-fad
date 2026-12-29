<?php

declare(strict_types=1);
/********************************************************************
 * Copyright (C) 2019 Darko Gjorgjijoski (https://darkog.com)
 *
 * This file is part of WP Batch Processing
 *
 * WP Batch Processing is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * WP Batch Processing is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with WP Batch Processing. If not, see <https://www.gnu.org/licenses/>.
 **********************************************************************/

// The direct-access guard runs as the file loads, before any test, and dies when it fires, so no test can reach it
// in this process; tests/Unit/Fad/LoadTimeTest.php pins it in a subprocess.
// @pest-mutate-ignore: RemoveNot
if (! defined('ABSPATH')) { // @pest-mutate-ignore: IfNegated
    exit('Direct access is not allowed.');
}

if (class_exists('WP_Batch')) {

    /**
     * Class MY_Example_Batch
     */
    class FaD_Provider_Nrc_Cache extends WP_Batch
    {
        /**
         * Unique identifier of each batch
         *
         * @var string
         */
        public $id = 'providers_cache_nrc_data';

        /**
         * Describe the batch
         *
         * @var string
         */
        public $title = 'Update Cache Providers NRC Data';

        /**
         * To setup the batch data use the push() method to add WP_Batch_Item instances to the queue.
         *
         * Note: If the operation of obtaining data is expensive, cache it to avoid slowdowns.
         */
        public function setup(): void
        {

            $cpt = 'provider'; // Define Custom Post Type (target)

            // Get all Providers
            $args = [
                'post_type' => $cpt,
                'orderby' => 'title',
                'order' => 'ASC',
                'posts_per_page' => -1,
                'post_status' => 'any',
                'no_found_rows' => true,
                'update_post_term_cache' => false,
                'cache_results' => false,
                // 'offset' => 50, // Change this to batch process
                // 'p' => '3215'
            ];

            $the_query = new WP_Query($args);

            // $users = get_users( array(
            // 	'number' => '40',
            // 	'role'   => 'author',
            // ) );

            if ($the_query->have_posts()) {
                while ($the_query->have_posts()) {
                    $the_query->the_post();
                    // get_the_ID() is an int inside the loop, so the cast changes nothing a test can observe.
                    $this->push(new WP_Batch_Item((int) get_the_ID(), ['id' => get_the_ID()])); // @pest-mutate-ignore: RemoveIntegerCast
                }
            }

            wp_reset_postdata();
        }

        /**
         * Handles processing of batch item. One at a time.
         *
         * In order to work it correctly you must return values as follows:
         *
         * - TRUE - If the item was processed successfully.
         * - WP_Error instance - If there was an error. Add message to display it in the admin area.
         *
         * @param  WP_Batch_Item  $item
         */
        public function process($item): bool
        {

            $p_id = $item->get_int_value('id');

            // error_log("ID: ".$t_id);

            if (! empty($p_id)) {

                // Get NRC Data
                $npi = WP_BP_Helper::acf_string(get_field('physician_npi', $p_id));

                if (! empty($npi)) {
                    // Update Cache
                    // Namespace in case of collision, since transients don't support groups like object caching.
                    $url = 'https://transparency.nrchealth.com/widget/api/org-profile/uams/npi/'.$npi.'/50';
                    $cache_key = 'nrc_backup_'.$npi;
                    $request = get_transient($cache_key);

                    if ($request === false) {
                        $response = wp_remote_get($url);

                        // A failed request is a WP_Error, and wp_remote_retrieve_body() reads one as an empty string,
                        // so the error has to be caught on the response: checked on the body it is never true, and a
                        // failure would be cached for 30 days as an empty body.
                        if (! is_wp_error($response)) {
                            // Cache failures for a short time, will speed up page rendering in the event of remote failure.
                            // set_transient( $cache_key, $request, MINUTE_IN_SECONDS * 15 );
                            // } else {
                            // Success, cache for a longer time.
                            set_transient($cache_key, wp_remote_retrieve_body($response), DAY_IN_SECONDS * 30);
                        }
                    }

                    // return $request;
                }

            }

            // // Retrieve the custom data
            // $author_id = $item->get_value( 'author_id' );

            // // Return WP_Error if the item processing failed (In our case we simply skip author with user id 5)
            // if ( $author_id == 5 ) {
            // 	return new WP_Error( 302, "Author skipped" );
            // }

            // Do the expensive processing here. eg. Sending email.
            // ...

            // Return true if the item processing is successful.
            return true;
        }

        /**
         * Called when specific process is finished (all items were processed).
         * This method can be overriden in the process class.
         */
        public function finish(): void
        {
            // Do something after process is finished.
            // You have $this->items, or other data you can set.
        }
    }

    /**
     * Initialize the batches.
     */
    function providers_cache_nrc_data_batch_processing_init(): void
    {
        $batch = new FaD_Provider_Nrc_Cache;
        WP_Batch_Processor::get_instance()->register($batch);
    }

    // Registers the batch as the file loads, before any test; tests/Unit/Fad/LoadTimeTest.php pins the hook, its priority and its argument count.
    // owner: @joshdaugherty, review: 2027-01-26
    add_action( // @pest-mutate-ignore: RemoveFunctionCall
        'wp_batch_processing_init',
        'providers_cache_nrc_data_batch_processing_init',
        // The priority, pinned by the same fresh-process test as the call.
        // owner: @joshdaugherty, review: 2027-01-26
        // @pest-mutate-ignore: DecrementInteger, IncrementInteger
        15,
        // The accepted argument count, pinned by the same test.
        // owner: @joshdaugherty, review: 2027-01-26
        // @pest-mutate-ignore: DecrementInteger, IncrementInteger
        1
    );
}
