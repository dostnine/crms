<?php

namespace App\Http\Controllers;

use App\Models\CommentReview;
use App\Models\CustomerComment;
use App\Support\FeedbackFilter;
use App\Support\FeedbackType;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Where an admin sorts clients' comments into commendations, suggestions,
 * complaints and general comments, or corrects one that is wrong.
 */
class FeedbackReviewController extends Controller
{
    private const PER_PAGE = 20;

    // check: old comments whose words disagree with how they are counted now;
    // unsorted: every old comment without a type.
    private const SHOWN = ['check', 'unsorted', 'complaints', 'all'];

    public function index(Request $request)
    {
        $show = in_array($request->show, self::SHOWN, true) ? $request->show : 'check';
        $search = trim((string) $request->search);
        $year = (int) $request->year ?: null;
        $page = max(1, (int) $request->page);

        $query = $this->comments($request->user())
            ->when($search !== '', fn ($q) => $q->where('comment', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->when($year, fn ($q) => $q->whereYear('customer_comments.created_at', $year))
            ->when($show === 'complaints', fn ($q) => $q->where('is_complaint', 1))
            ->when(in_array($show, ['check', 'unsorted'], true), fn ($q) => $q->whereNull('feedback_type'));

        // "None", "n/a" and the like are left out of every report, so there is
        // nothing to sort in them. That and the guess are worked out here
        // rather than in SQL, on just the columns they need.
        $ids = (clone $query)
            ->select('customer_comments.id', 'comment', 'is_complaint')
            ->when($show === 'check', fn ($q) => $q->selectSub($this->lowestRating(), 'lowest_rating'))
            ->orderByDesc('customer_comments.created_at')
            ->orderByDesc('customer_comments.id')
            ->toBase()
            ->get()
            ->filter(fn ($c) => FeedbackFilter::isMeaningful($c->comment))
            ->when($show === 'check', fn ($rows) => $rows->filter(
                fn ($c) => (bool) $c->is_complaint !== ($this->guess($c) === FeedbackType::COMPLAINT)
            ))
            ->pluck('id')
            ->values();

        // Sorting the last comments of the last page leaves that page empty.
        $page = min($page, max(1, (int) ceil($ids->count() / self::PER_PAGE)));

        $comments = new LengthAwarePaginator(
            $this->rows($ids->forPage($page, self::PER_PAGE)->values()),
            $ids->count(),
            self::PER_PAGE,
            $page
        );

        return Inertia::render('Libraries/FeedbackReview/Index')
            ->with('comments', $comments)
            ->with('show', $show)
            ->with('search', $search)
            ->with('year', $year)
            ->with('years', $this->comments($request->user())
                ->whereNotNull('customer_comments.created_at')
                ->selectRaw('distinct year(customer_comments.created_at) as year')
                ->orderByDesc('year')
                ->pluck('year'));
    }

    public function update(Request $request)
    {
        $items = $request->validate([
            'items' => ['required', 'array', 'max:' . self::PER_PAGE],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.type' => ['required', Rule::in(FeedbackType::ALL)],
        ])['items'];

        $user = $request->user();

        DB::transaction(function () use ($items, $user) {
            foreach ($items as $item) {
                $comment = $this->comments($user)->lockForUpdate()->findOrFail($item['id']);

                CommentReview::create([
                    'customer_comment_id' => $comment->id,
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'old_type' => $comment->feedback_type,
                    'old_is_complaint' => (bool) $comment->is_complaint,
                    'new_type' => $item['type'],
                ]);

                // The dates of a comment are the client's, not the review's.
                $comment->timestamps = false;
                $comment->feedback_type = $item['type'];
                $comment->is_complaint = $item['type'] === FeedbackType::COMPLAINT;
                $comment->save();
            }
        });

        return Redirect::back();
    }

    // The comments this admin's reports cover: those of their region.
    private function comments($user)
    {
        return CustomerComment::query()
            ->when($user->region_id, fn ($q, $region) => $q->whereExists(
                fn ($sub) => $sub->from('c_s_f_forms')
                    ->whereColumn('c_s_f_forms.customer_id', 'customer_comments.customer_id')
                    ->where('c_s_f_forms.region_id', $region)
            ));
    }

    // 6 is "N/A", not a high rating.
    private function lowestRating()
    {
        return DB::table('customer_attribute_ratings')
            ->selectRaw('min(rate_score)')
            ->whereColumn('customer_attribute_ratings.customer_id', 'customer_comments.customer_id')
            ->whereBetween('rate_score', [1, 5]);
    }

    private function guess($comment): string
    {
        return FeedbackType::suggest(
            $comment->comment,
            $comment->lowest_rating === null ? null : (int) $comment->lowest_rating
        );
    }

    private function rows($ids)
    {
        $reviews = CommentReview::whereIn('customer_comment_id', $ids)->orderBy('id')->get()->groupBy('customer_comment_id');
        $units = DB::table('c_s_f_forms')
            ->join('customer_comments', 'customer_comments.customer_id', '=', 'c_s_f_forms.customer_id')
            ->leftJoin('units', 'units.id', '=', 'c_s_f_forms.unit_id')
            ->whereIn('customer_comments.id', $ids)
            ->pluck('units.unit_name', 'customer_comments.id');

        $comments = CustomerComment::whereIn('id', $ids)
            ->select('customer_comments.*')
            ->selectSub($this->lowestRating(), 'lowest_rating')
            ->get()
            ->keyBy('id');

        return $ids->map(function ($id) use ($comments, $reviews, $units) {
            $comment = $comments[$id];

            return [
                'id' => $comment->id,
                'text' => $comment->comment,
                'unit' => $units[$id] ?? '',
                'date' => optional($comment->created_at)->format('M d, Y') ?? '',
                'lowest_rating' => $comment->lowest_rating === null ? null : (int) $comment->lowest_rating,
                'type' => $comment->feedback_type,
                'is_complaint' => (bool) $comment->is_complaint,
                'suggested' => $this->guess($comment),
                'reviews' => ($reviews[$id] ?? collect())->map(fn ($r) => [
                    'by' => $r->user_name,
                    'at' => $r->created_at->copy()->timezone('Asia/Manila')->format('M d, Y g:i A'),
                    'from' => $r->old_type ?? ($r->old_is_complaint ? FeedbackType::COMPLAINT : FeedbackType::COMMENT),
                    'to' => $r->new_type,
                ])->values(),
            ];
        });
    }
}
