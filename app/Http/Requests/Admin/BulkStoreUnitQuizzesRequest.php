<?php

namespace App\Http\Requests\Admin;

class BulkStoreUnitQuizzesRequest extends BulkStoreTestQuestionsRequest
{
    // FR-A11, AC-59: unit quiz batches use the same validated CSV/manual shape as test banks.
}
