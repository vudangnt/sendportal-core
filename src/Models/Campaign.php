<?php

declare(strict_types=1);

namespace Sendportal\Base\Models;

use Carbon\Carbon;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Sendportal\Base\Segments\SegmentResolver;
use Sendportal\Base\Segments\SegmentRule;
use Sendportal\Base\Segments\SegmentRuleMismatchException;

/**
 * @property int $id
 * @property int $workspace_id
 * @property string $name
 * @property int $status_id
 * @property int|null $template_id
 * @property int|null $email_service_id
 * @property string|null $subject
 * @property string|null $content
 * @property string|null $from_name
 * @property string|null $from_email
 * @property string|null $reply_to_email
 * @property string|null $exclude_emails
 * @property bool $is_open_tracking
 * @property bool $is_click_tracking
 * @property int|null $open_count
 * @property int|null $click_count
 * @property bool $save_to_draft
 * @property bool $send_to_all
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property EloquentCollection $tags
 * @property CampaignStatus $status
 * @property Template|null $template
 * @property EmailService|null $email_service
 * @property EloquentCollection $messages
 * @property EloquentCollection $sent_messages
 * @property EloquentCollection $opens
 * @property EloquentCollection $clicks
 *
 * @property-read int $active_subscriber_count_attribute
 * @property-read int $sent_count
 * @property-read int $unsent_count
 * @property-read string $sent_count_formatted
 * @property-read float|int $open_ratio
 * @property-read float|int $click_ratio
 * @property-read float|int $bounce_ratio
 * @property-read string|null $merged_content
 * @property-read bool $draft
 * @property-read bool $queued
 * @property-read bool $sending
 * @property-read bool $sent
 * @property-read bool $cancelled
 * @property-read bool $unique_open_count
 * @property-read bool $total_open_count
 * @property-read bool $unique_click_count
 * @property-read bool $total_click_count
 *
 * @method static CampaignFactory factory
 */
class Campaign extends BaseModel
{
    use HasFactory, SoftDeletes;

    // NOTE(david): we require this because of namespace issues when resolving factories from models
    // not in the default `App\Models` namespace.
    protected static function newFactory()
    {
        return CampaignFactory::new();
    }

    /** @var string */
    protected $table = 'sendportal_campaigns';

    /** @var array */
    protected $guarded = [];

    /**
     * We can't use boolean fields on this model because we have multiple points to update from the controller.
     *
     * @var array
     */
    protected $booleanFields = [];

    /** @var array */
    protected $casts = [
        'status_id' => 'int',
        'workspace_id' => 'int',
        'template_id' => 'int',
        'email_service_id' => 'int',
        'is_open_tracking' => 'bool',
        'is_click_tracking' => 'bool',
        'scheduled_at' => 'datetime',
        'save_as_draft' => 'bool',
        'send_to_all' => 'bool',
    ];

    public const CHE_DO_LEGACY = 'legacy';
    public const CHE_DO_SEGMENT = 'segment';

    /**
     * Tags this campaign was sent to.
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'sendportal_campaign_tag')->withTimestamps();
    }

    /**
     * Tags this campaign was sent to.
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'sendportal_campaign_location')->withTimestamps();
    }

    /**
     * Skills this campaign was sent to.
     */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'sendportal_campaign_skill')->withTimestamps();
    }

    /**
     * Industries this campaign was sent to.
     */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class, 'sendportal_campaign_industry')->withTimestamps();
    }

    /**
     * Levels this campaign was sent to.
     */
    public function levels(): BelongsToMany
    {
        return $this->belongsToMany(Level::class, 'sendportal_campaign_level')->withTimestamps();
    }


    /**
     * Status of the campaign.
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(CampaignStatus::class);
    }

    /**
     * Template used in the campaign.
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /**
     * Email Service used for the campaign.
     */
    public function email_service(): BelongsTo
    {
        return $this->belongsTo(EmailService::class);
    }

    /**
     * All of a campaigns's messages.
     */
    public function messages(): MorphMany
    {
        return $this->morphMany(Message::class, 'source');
    }

    /**
     * All of a campaign's sent messages.
     */
    public function sent_messages(): MorphMany
    {
        return $this->morphMany(Message::class, 'source')->whereNotNull('sent_at');
    }

    /**
     * All of a campaign's opened messages.
     */
    public function opens(): MorphMany
    {
        return $this->morphMany(Message::class, 'source')->whereNotNull('opened_at');
    }

    /**
     * All of the campaign's clicked messages.
     */
    public function clicks(): MorphMany
    {
        return $this->morphMany(Message::class, 'source')->whereNotNull('clicked_at');
    }

    /**
     * Cách nhắm mục tiêu, đã chuẩn hoá. Cột này KHÔNG có chỗ nào ghi trong app — người vận
     * hành phải gõ tay câu UPDATE — nên một chữ hoa gõ nhầm mà rơi êm về legacy là gửi cho
     * 7.038 người thay vì 60, và preview cũng báo đúng con số sai đó. Thà ném lỗi.
     *
     * Hai người đọc cột này (CreateMessages::handle và accessor ngay dưới) PHẢI đi qua đây,
     * đừng so `=== 'segment'` tại chỗ nữa: lệch một chỗ là preview và đường gửi nói khác nhau.
     */
    public function cheDoNhamMuc(): string
    {
        $giaTri = strtolower(trim((string) ($this->targeting_mode ?? self::CHE_DO_LEGACY)));

        if ($giaTri === '') {
            return self::CHE_DO_LEGACY;
        }

        if (!in_array($giaTri, [self::CHE_DO_LEGACY, self::CHE_DO_SEGMENT], true)) {
            throw new InvalidArgumentException(
                'targeting_mode không hợp lệ: "' . $this->targeting_mode . '" (campaign '
                . $this->id . '). Chỉ nhận "legacy" hoặc "segment".'
            );
        }

        return $giaTri;
    }

    public function getActiveSubscriberCountAttribute(): int
    {
        // Chế độ segment đếm bằng chính engine sẽ gửi, không thể dùng phép hợp bên dưới:
        // hợp cho ra số lớn hơn thật, làm preview sai và exceedsQuota chặn nhầm.
        //
        // Điều kiện phải TRÙNG KHỚP với CreateMessages::handle(), nơi cũng chỉ xét
        // cheDoNhamMuc(). Thêm `!send_to_all` vào đây là mở đường cho đúng ca tệ nhất:
        // chọn "All subscribers" trên campaign segment thì accessor rơi xuống nhánh
        // legacy và báo ~80.000 người — con số sẽ KHÔNG bao giờ được gửi, vì pipeline
        // ném SegmentTargetingConflictException và huỷ campaign.
        //
        // cheDoNhamMuc() NÉM khi mode lạ. Ở đây KHÔNG được để nó nổi lên: accessor này
        // nuôi exceedsQuota() và CampaignCancellationController, ném ra là chặn luôn đường
        // cứu của người vận hành — họ hết cách huỷ campaign đang hỏng. Trả 0 như nhánh
        // SegmentRuleMismatchException bên dưới, và KHÔNG rơi xuống phép hợp legacy: con số
        // legacy ở đây là con số sẽ không bao giờ được gửi (đường gửi tự huỷ campaign).
        try {
            $cheDo = $this->cheDoNhamMuc();
        } catch (InvalidArgumentException $e) {
            Log::error('- targeting_mode lạ, không đếm được người nhận, trả 0. campaign_id='
                . $this->id . ' loi=' . $e->getMessage());

            return 0;
        }

        if ($cheDo === self::CHE_DO_SEGMENT) {
            $rule = SegmentRule::fromTags($this->tags);

            if ($rule->isEmpty()) {
                return 0;
            }

            try {
                return app(SegmentResolver::class)->count($this->workspace_id, $rule);
            } catch (SegmentRuleMismatchException $e) {
                // Accessor này nuôi exceedsQuota() và CampaignCancellationController.
                // Trả 0 để nó KHÔNG NÉM — chỉ vậy thôi, đừng đọc thành "đã an toàn":
                // với campaign save_as_draft đã sinh sẵn N>0 message, allDraftsCreated()
                // so 0 === N ra false và màn huỷ vẫn chặn. 0 chỉ đổi lỗi 500 thành một
                // kiểu chặn khác, chưa gỡ được ca đó. Đường gửi thì đã có chốt riêng tự
                // huỷ campaign.
                Log::error('- Không đếm được người nhận segment, trả 0. campaign_id=' . $this->id
                    . ' loi=' . $e->getMessage());

                return 0;
            }
        }

        return Subscriber::where('workspace_id', $this->workspace_id)
            ->whereNull('unsubscribed_at')
            ->when(!$this->send_to_all, function (Builder $query) {
                $query->whereHas('tags', function (Builder $subQuery) {
                    $subQuery->whereIn('sendportal_tags.id', $this->tags->pluck('id'));
                });
            })
            ->count();
    }

    public function getSentCountAttribute(): int
    {
        return $this->sent_messages->count();
    }

    public function getUnsentCountAttribute(): int
    {
        if ($this->messages->count()) {
            return ($this->messages->count() - $this->sent_count);
        }

        return $this->active_subscriber_count;
    }

    public function getSentCountFormattedAttribute(): string
    {
        $value = $this->sent_count;

        if ($value > 999999) {
            return round($value / 1000000) . 'm';
        }

        if ($value > 9999 && $value <= 999999) {
            return round($value / 1000) . 'k';
        }

        return (string)$value;
    }

    /**
     * Get the campaigns's open ratio as an attribute.
     *
     * @return float|int
     * @todo this needs to be refactored, because its running a query per row when list the campaigns
     */
    public function getOpenRatioAttribute()
    {
        if ($openCount = $this->opens->count()) {
            return $openCount / $this->sent_count;
        }

        return 0;
    }

    /**
     * Get the campaigns's click ratio as an attribute.
     *
     * @return float|int
     * @todo this needs to be refactored, because its running a query per row when list the campaigns
     */
    public function getClickRatioAttribute()
    {
        if ($clickCount = $this->clicks->count()) {
            return $clickCount / $this->sent_count;
        }

        return 0;
    }

    /**
     * Get the campaigns's click ratio as an attribute.
     *
     * @return float|int
     * @todo this needs to be refactored, because its running a query per row when list the campaigns
     */
    public function getBounceRatioAttribute()
    {
        if ($bounceCount = $this->messages->whereNotNull('bounced_at')->count()) {
            return $bounceCount / $this->sent_count;
        }

        return 0;
    }

    /**
     * Get the merged content for this email, including the template content.
     */
    public function getMergedContentAttribute(): ?string
    {
        if ($this->template_id) {
            return str_replace(['{{content}}', '{{ content }}'], $this->content ?? '', $this->template->content);
        }

        return $this->content;
    }

    /**
     * Whether the campaign is a draft.
     */
    public function getDraftAttribute(): bool
    {
        return $this->status_id === CampaignStatus::STATUS_DRAFT;
    }

    /**
     * Whether the campaign has been queued for sending.
     */
    public function getQueuedAttribute(): bool
    {
        return $this->status_id === CampaignStatus::STATUS_QUEUED;
    }

    /**
     * Whether the campaign has been sent.
     */
    public function getSendingAttribute(): bool
    {
        return $this->status_id === CampaignStatus::STATUS_SENDING;
    }

    /**
     * Whether the campaign has been sent.
     */
    public function getSentAttribute(): bool
    {
        return $this->status_id === CampaignStatus::STATUS_SENT;
    }

    /**
     * Whether the campaign has been cancelled.
     */
    public function getCancelledAttribute(): bool
    {
        return $this->status_id === CampaignStatus::STATUS_CANCELLED;
    }

    /**
     * Get the number of unique opens for the campaign.
     */
    public function getUniqueOpenCountAttribute(): int
    {
        return $this->opens()->count();
    }

    /**
     * Get the total number of opens for the campaign.
     */
    public function getTotalOpenCountAttribute(): int
    {
        return (int)$this->opens()->sum('open_count');
    }

    /**
     * Get the number of unique clicks for the campaign.
     */
    public function getUniqueClickCountAttribute(): int
    {
        return $this->clicks()->count();
    }

    /**
     * Get the total number of opens for the campaign.
     */
    public function getTotalClickCountAttribute(): int
    {
        return (int)$this->clicks()->sum('click_count');
    }

    public function formatCount(int $count): string
    {
        if ($count > 999999) {
            return round($count / 1000000) . 'm';
        }

        if ($count > 9999 && $count <= 999999) {
            return round($count / 1000) . 'k';
        }

        return (string)$count;
    }

    public function getActionRatio(int $actionCount, int $sentCount)
    {
        if ($actionCount) {
            return $actionCount / $sentCount;
        }

        return 0;
    }

    /**
     * Determine whether the campaign can be cancelled.
     */
    public function canBeCancelled(): bool
    {
        // we can cancel campaigns that still have draft messages, because they haven't been entirely dispatched
        // a campaign that doesn't have any more draft messages (i.e. they have all been sent) cannot be cancelled, because the campaign is completed

        if (
            $this->status_id === CampaignStatus::STATUS_SENT
            && $this->save_as_draft
            && $this->sent_count !== $this->messages()->count()
        ) {
            return true;
        }

        return in_array($this->status_id, [CampaignStatus::STATUS_QUEUED, CampaignStatus::STATUS_SENDING], true);
    }

    /**
     * Determine whether all drafts have been created for a campaign.
     */
    public function allDraftsCreated(): bool
    {
        if (!$this->save_as_draft) {
            return true;
        }

        return $this->active_subscriber_count === $this->messages()->count();
    }
}
