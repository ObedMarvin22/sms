<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Chat\AnnouncementReplyOptions;
use App\Actions\ParentApp\ListParentAnnouncements;
use App\Http\Resources\V1\AnnouncementResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AnnouncementsController extends ParentController
{
    public function index(Request $request, ListParentAnnouncements $announcements): AnonymousResourceCollection
    {
        return AnnouncementResource::collection($announcements->handle($this->guardian($request)));
    }

    /**
     * One announcement. A class teacher's notice also says how to reply privately (reply_to).
     */
    public function show(Request $request, int $announcement, ListParentAnnouncements $announcements, AnnouncementReplyOptions $replies): AnnouncementResource
    {
        $guardian = $this->guardian($request);
        $item = $announcements->find($guardian, $announcement);

        return new AnnouncementResource($item->setAttribute('reply_to', $replies->handle($guardian, $item)));
    }
}
