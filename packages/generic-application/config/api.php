<?php

use App\Models\Auction;
use App\Models\AuctionDeal;
use App\Models\Comment;
use App\Models\Kas;
use App\Models\Location;
use App\Models\People;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\RiwayatCekLokasi;
use App\Models\SocialMedia;
use App\Models\SocialMediaPost;
use App\Models\Transaction;
use App\Models\User;

return [

    /*
    | Existing privileged bearer token for internal reads and all writes.
    | Set API_WRITE_TOKEN in .env. When unset, the middleware fails closed.
    */
    'write_token' => env('API_WRITE_TOKEN'),

    /*
    | Resources exposed under /api/v1/{slug}.
    | - Generic reads require the existing token unless public_read is true.
    | - Public property/Loker controllers keep their explicit public contracts.
    | - Response fields are explicit; new model columns are not exposed by default.
    | - Writes (store/update/destroy) require the bearer token.
    | - `with` is eager-loaded for both list and detail.
    | - `read_only` resources omit POST/PUT/DELETE routes.
    */
    'resources' => [
        'auctions' => ['model' => Auction::class, 'with' => [], 'read_only' => true],
        'auction-deals' => ['model' => AuctionDeal::class, 'with' => ['auction:id,title,slug', 'buyer:id,name,whatsapp_number', 'agent:id,name']],
        'comments' => ['model' => Comment::class, 'with' => ['user:id,name', 'people:id,name', 'property:id,title,slug']],
        'kas' => ['model' => Kas::class, 'with' => ['transaction:id,property_id', 'createdBy:id,name']],
        'locations' => ['model' => Location::class, 'with' => ['parent:id,name,full_path'], 'public_read' => true],
        'people' => ['model' => People::class, 'with' => []],
        'properties' => ['model' => Property::class, 'with' => ['category:id,name,full_path', 'location:id,name,full_path'], 'write_excluded' => ['link_gmaps_share']],
        'property-categories' => ['model' => PropertyCategory::class, 'with' => ['parent:id,name,full_path'], 'public_read' => true],
        'riwayat-cek-lokasi' => ['model' => RiwayatCekLokasi::class, 'with' => ['buyer:id,name', 'property:id,title,slug']],
        'social-media' => ['model' => SocialMedia::class, 'with' => []],
        'social-media-posts' => ['model' => SocialMediaPost::class, 'with' => ['property:id,title,slug', 'creator:id,name']],
        'transactions' => ['model' => Transaction::class, 'with' => ['buyer', 'notaris', 'listingAgent', 'buyerAgent', 'property:id,title,slug', 'createdBy:id,name']],
        'users' => ['model' => User::class, 'with' => ['postingSosmedAs:id,name']],
    ],

    // Deliberately independent of Model::$fillable / $appends. Model changes
    // must not silently widen either the public or privileged API response.
    'response_fields' => [
        'auctions' => ['id', 'external_id', 'title', 'slug', 'harga_limit', 'nilai_jaminan', 'tanggal_lelang', 'status', 'photos', 'last_synced_at', 'created_at', 'updated_at'],
        'auction-deals' => ['id', 'auction_id', 'buyer_person_id', 'agent_user_id', 'buyer_name', 'buyer_phone', 'commission_rate', 'upfront_fee_amount', 'upfront_fee_paid_at', 'agreement_signed_at', 'down_payment_amount', 'down_payment_paid_at', 'max_bid_amount', 'bid_status', 'win_price', 'commission_amount', 'settlement_status', 'status', 'notes', 'created_at', 'updated_at'],
        'comments' => ['id', 'user_id', 'people_id', 'property_id', 'content', 'image_url', 'created_at', 'updated_at'],
        'kas' => ['id', 'type', 'amount', 'description', 'notes', 'transaction_date', 'transaction_id', 'category', 'kas_unit_id', 'created_by', 'created_at', 'updated_at'],
        'locations' => ['id', 'name', 'slug', 'parent_id', 'full_path', 'created_at', 'updated_at'],
        'people' => ['id', 'name', 'whatsapp_number', 'category', 'note', 'property_interest', 'location_interest', 'min_budget', 'max_budget', 'property_categories_interest', 'locations_interest', 'location_interest_details', 'min_luas_tanah', 'max_luas_tanah', 'buyer_status', 'created_by', 'created_at', 'updated_at'],
        'properties' => ['id', 'title', 'slug', 'type', 'status', 'price', 'category_id', 'location_id', 'created_at', 'updated_at'],
        'property-categories' => ['id', 'name', 'slug', 'parent_id', 'full_path', 'created_at', 'updated_at'],
        'riwayat-cek-lokasi' => ['id', 'buyer_id', 'property_id', 'note', 'cek_at', 'created_by', 'created_at', 'updated_at'],
        'social-media' => ['id', 'name', 'url', 'icon', 'wajib', 'created_at', 'updated_at'],
        'social-media-posts' => ['id', 'property_id', 'created_by', 'status', 'social_media_links', 'created_at', 'updated_at'],
        'transactions' => ['id', 'buyer_id', 'notaris_id', 'listing_agent_id', 'buyer_agent_id', 'listing_agent_bagi_hasil_percentage', 'buyer_agent_bagi_hasil_percentage', 'property_id', 'status', 'total_commission', 'commission_payments', 'notes', 'created_by', 'harga_deal_global', 'created_at', 'updated_at'],
        'users' => ['id', 'name', 'email', 'github_username', 'whatsapp_number', 'role', 'sorting_logic', 'sorting_randomized_at', 'posting_sosmed_as_id', 'created_at', 'updated_at'],
    ],

    'relation_response_fields' => [
        'auction' => ['id', 'title', 'slug'],
        'buyerPerson' => ['id', 'name', 'whatsapp_number'],
        'agentUser' => ['id', 'name'],
        'agent' => ['id', 'name'],
        'user' => ['id', 'name'],
        'people' => ['id', 'name'],
        'property' => ['id', 'title', 'slug'],
        'transaction' => ['id', 'property_id'],
        'createdBy' => ['id', 'name'],
        'parent' => ['id', 'name', 'full_path'],
        'category' => ['id', 'name', 'full_path'],
        'location' => ['id', 'name', 'full_path'],
        'buyer' => ['id', 'name', 'whatsapp_number'],
        'creator' => ['id', 'name'],
        'notaris' => ['id', 'name'],
        'listingAgent' => ['id', 'name', 'role'],
        'buyerAgent' => ['id', 'name', 'role'],
        'postingSosmedAs' => ['id', 'name'],
    ],

];
