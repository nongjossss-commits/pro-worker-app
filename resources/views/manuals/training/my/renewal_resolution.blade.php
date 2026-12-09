{{-- Training Edition: Renewal Resolution (Myanmar) --}}

<div class="training-intro">
    <h3 class="training-intro-title">
        <i class="bi bi-arrow-clockwise"></i> {{ __('Renewal Resolution') }} — {{ __('Manage cabinet resolutions for worker renewal') }}
    </h3>
    <p class="training-intro-desc">
        <strong>"Renewal Resolution"</strong> မီနူးသည် သက်တမ်းကုန်ဆုံးခါနီး ဝန်ထမ်းများကို <strong>သက်တမ်းတိုးရန်</strong> ကက်ဘိနက် ဆုံးဖြတ်ချက်များကို စီမံသည်။
        Registration Resolution နှင့် တူညီသော ယန္တရားကို အသုံးပြုသည် — သို့သော် အလုပ်လုပ်ခွင့်ပြုချက် သို့မဟုတ် ဗီဇာ သက်တမ်းကုန်ဆုံးခါနီး ရှိပြီးသား ဝန်ထမ်းများကို အာရုံစိုက်သည်
    </p>
    <div class="training-role-row">
        <span class="role-pill role-admin">Super Admin</span>
        <span class="role-pill role-admin">Admin</span>
        <span class="role-pill role-admin">Staff</span>
        <span class="role-pill role-readonly">Caretaker (နေ့စဉ်အလုပ်)</span>
    </div>
</div>

<section class="training-slide">
    <div class="slide-number">STEP 1</div>
    <h2 class="slide-title">မီနူးကို ဖွင့်ပြီး ဆုံးဖြတ်ချက် tab ရွေးရန်</h2>

    @include('manuals.training._screenshot', [
        'src' => 'renewal_resolution/01-tab-bar',
        'alt' => 'Renewal Resolution ပင်မစာမျက်နှာ + tab bar',
        'caption' => 'Renewal Resolution — tab တစ်ခုစီသည် သက်တမ်းတိုးမှု အဆင့်တစ်ခု',
        'callouts' => [
            '<strong>Tab Bar:</strong> ဥပမာ "2025 Renewal Round 1"',
            '<strong>Stats ကတ်များ:</strong> စုစုပေါင်းဝန်ထမ်း / ပြီးစီး / ကျန်ရှိနေ',
            '<strong>Filter pills:</strong> တိုးတက်မှုအပေါ် အခြေခံသော အရောင် ၅ ခု',
        ],
    ])

    <div class="slide-instructions">
        <ol>
            <li>Sidebar → <strong>P Production</strong> → <strong>Renewal Resolution</strong></li>
            <li>လိုချင်သော ဆုံးဖြတ်ချက်၏ tab ကို နှိပ်ပါ</li>
            <li>အပေါ်ပိုင်းရှိ အကျဉ်းချုပ်ကတ်များတွင် ခြုံငုံသုံးသပ်ချက် ကြည့်ပါ</li>
            <li>အမည်အောက်: Super Admin ရွေးထားသော အသေးစိတ် ၆ ခုအထိ (ဝန်ထမ်းမီနူးနှင့် တူ) · တစ်ခုချင်း ကူးယူရန် <i class="bi bi-copy"></i> ကိုနှိပ်ပါ</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 2</div>
    <h2 class="slide-title">Filter pills — တိုးတက်မှုအလိုက် စစ်ထုတ်ရန်</h2>

    @include('manuals.training._screenshot', [
        'src' => 'renewal_resolution/02-filter-pills',
        'alt' => 'အရောင် ၅ ခု ပါသော filter pills',
        'caption' => 'Filter pills — တစ်ပြိုင်နက် များစွာ ရွေးနိုင်သည်',
        'callouts' => [
            '<strong>⚪ မသက်တမ်းတိုးသေးပါ:</strong> မစတင်သေးသော ဝန်ထမ်းများ',
            '<strong>🟣 ဗီဇာ အသစ်ပြောင်းပြီး:</strong> ဗီဇာ သက်တမ်းတိုးပြီး၊ WP ကျန်နေ',
            '<strong>🟡 အလုပ်လုပ်ခွင့်ပြုချက် အသစ်ပြောင်းပြီး:</strong> WP သက်တမ်းတိုးပြီး၊ ဗီဇာ ကျန်နေ',
            '<strong>🔵 လုံးဝ သက်တမ်းတိုးပြီး – အပြီးသတ်ရန် အသင့်:</strong> နှစ်ခုစလုံး ပြီးပြီ၊ ပိတ်ရန် အသင့်',
            '<strong>🟢 အပြီးသတ်ပြီး:</strong> ပိတ်သိမ်းပြီး',
        ],
    ])

    <div class="slide-instructions">
        <ol>
            <li>စစ်ထုတ်လိုသော အခြေအနေ pill ကို နှိပ်ပါ</li>
            <li>တစ်ပြိုင်နက် များစွာ ရွေးနိုင်သည် (on/off toggle)</li>
            <li>pill အတွင်းရှိ နံပါတ်သည် ထို filter နှင့် ကိုက်ညီသော အရေအတွက်ကို ပြသသည်</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 3</div>
    <h2 class="slide-title">Auto Settings ချိန်ညှိရန် (tab တစ်ခုချင်း)</h2>

    @include('manuals.training._screenshot', [
        'src' => 'renewal_resolution/03-auto-settings',
        'alt' => 'သက်တမ်းတိုးမှု tab အတွက် Auto Settings popup',
        'caption' => 'Auto Settings — tab တစ်ခုချင်း ပစ်မှတ် သက်တမ်းကုန်ရက်များ သတ်မှတ်ရန်',
        'callouts' => [
            '<strong>Popup ခေါင်းစဉ်တွင် tab အမည် ပြသသည်:</strong> အခြား tab များနှင့် ရှုပ်ထွေးမှု မဖြစ်စေရန်',
            '<strong>Auto WP/Visa Expiry:</strong> ဤ tab အတွက် အသုံးပြုမည့် သက်တမ်းကုန်ရက်',
            '<strong>Auto MOU Group:</strong> ဤ tab အတွက် MOU အမျိုးအစား',
            '<strong>Save Settings:</strong> ဤ tab တစ်ခုတည်းသာ သက်ရောက်သည်',
        ],
    ])

    <div class="slide-instructions">
        <ol>
            <li>tab တစ်ခုကို ဖွင့်ပါ → <strong>"Auto Settings"</strong> ကို နှိပ်ပါ</li>
            <li>ပစ်မှတ် သက်တမ်းကုန်ရက်များ ဖြည့်ပါ</li>
            <li>Save ကို နှိပ်ပါ</li>
            <li>ကိုက်ညီသော သက်တမ်းကုန်ရက်ရှိသော ဝန်ထမ်းများ → tab ထဲသို့ အလိုအလျောက် ဆွဲယူသည်</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 4</div>
    <h2 class="slide-title">တိုးတက်မှု ခြေရာခံ + အဆင့်များ ခြစ်ရန်</h2>

    @include('manuals.training._screenshot', [
        'src' => 'renewal_resolution/04-progress-tracking',
        'alt' => 'တိုးတက်မှု အဆင့်များ ပါဝင်သော အလုပ်ရှင်ကတ်',
        'caption' => 'Employer card — ဝန်ထမ်းတစ်ဦးစီတွင် ခြစ်ရမည့် အဆင့်များ ရှိသည်',
        'callouts' => [
            '<strong>ဝန်ထမ်းကတ်:</strong> တိုးတက်မှုအပေါ် အခြေခံ၍ အရောင် ပြောင်းလဲသည် (အရောင် ၅ ခု)',
            '<strong>အဆင့် checkbox များ:</strong> အဆင့်တစ်ခုစီ ပြီးသည့်အခါ ခြစ်ပါ',
            '<strong>ကတ် အပေါ်ဆုံးသို့ ရွေ့သည်:</strong> တစ်ခုခု ခြစ်/ဒေတာပြင်တိုင်း → refresh လုပ်ပါက နောက်ဆုံးကတ် အပေါ်ဆုံးတွင် ရှိသည်',
        ],
    ])

    <div class="slide-instructions">
        <ol>
            <li>အလုပ်ရှင်ကတ်ကို ဖွင့်ပါ</li>
            <li>အဆင့်တစ်ခုစီအတွက် checkbox ကို ခြစ်ပါ</li>
            <li>ဝန်ထမ်းကတ်၏ အရောင်သည် တိုးတက်မှုအပေါ် အခြေခံ၍ ပြောင်းလဲသည်</li>
            <li>လုံးဝ သက်တမ်းတိုးပြီးသည့်အခါ → အစိမ်းရောင်ပြောင်းသည် → အလုပ်ကို ပိတ်ရန် <strong>"Finish"</strong> ကို နှိပ်ပါ</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 5</div>
    <h2 class="slide-title">အကျဉ်းချုပ် Stat ကတ်များ + ခြုံငုံသုံးသပ်ချက်</h2>

    @include('manuals.training._screenshot', [
        'src' => 'renewal_resolution/05-stats-cards',
        'alt' => 'စာမျက်နှာ အပေါ်ပိုင်းရှိ အကျဉ်းချုပ် stat ကတ်များ',
        'caption' => 'Summary Stat Cards — ဤ tab ၏ ခြုံငုံသုံးသပ်ချက်',
        'callouts' => [
            '<strong>စုစုပေါင်း ဝန်ထမ်း:</strong> ဤဆုံးဖြတ်ချက်တွင် စုစုပေါင်း',
            '<strong>စုစုပေါင်း ပယ်ဖျက်:</strong> ပယ်ဖျက်ခံရသူများ',
            '<strong>ဒေတာဘေ့စ်တွင် မှတ်တမ်းတင်ပြီး:</strong> ပြီးစီးပြီး',
            '<strong>ဇီဝအချက်အလက် စုဆောင်းပြီး:</strong> ဇီဝအချက်အလက် စုဆောင်းပြီးသား',
            '<strong>စုစုပေါင်း အလုပ်ရှင်:</strong> ဤ tab ရှိ အလုပ်ရှင် အရေအတွက်',
        ],
    ])

    <div class="slide-tip">
        💡 <strong>Stat ကတ်ကို နှိပ်ပါ:</strong> = ထိုအမျိုးအစားသို့ ချက်ချင်း စစ်ထုတ်သည် (ဥပမာ "Finished" ကို နှိပ်ပါက → ပြီးစီးသူများကိုသာ စစ်ထုတ်သည်)
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 6</div>
    <h2 class="slide-title">ဝန်ထမ်းထည့်နည်း ၃ မျိုး + မှတ်ပုံတင်ဆုံးဖြတ်ချက်မှ ဝန်ထမ်းများ</h2>

    <div class="slide-instructions">
        <ol>
            <li><strong>ဝန်ထမ်းထည့်</strong>: ရှိပြီးသားရွေး / အသစ်ဖန်တီး / Excel import — ဖွင့်ထားသော tab ထဲသာ</li>
            <li><strong>မှတ်ပုံတင်ဆုံးဖြတ်ချက် ပြီးဆုံးပြီး</strong> သက်တမ်းကုန်ရက် ပစ်မှတ်ရက်နှင့် တူသော ဝန်ထမ်းများ ဤ tab သို့ ရွှေ့လာသည် (မှတ်ပုံတင်မှ ထွက်) · မပြီးသေး သို့မဟုတ် ပယ်ဖျက်ခံရသူများကို ဆွဲမသွင်း — ဆုံးဖြတ်ချက် နှစ်ခု ချိတ်ဆက်မထား</li>
            <li>အလုပ်ထွက်ကြောင်း အကြောင်းကြားပြီးသူများ အလုပ်ရှင်ဟောင်း၏ သက်တမ်းတိုး tab တွင် မပေါ်တော့</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 7</div>
    <h2 class="slide-title">ဝန်ထမ်းရွေးခြင်း + အဖွဲ့ခွဲခြင်း</h2>

    <div class="slide-instructions">
        <ol>
            <li>ပြီးသူများ ၂၄ နာရီ ရှိပြီးနောက် <strong>မှတ်တမ်း</strong> သို့ ရွှေ့သည် (အလုပ်ရှင်ကတ်ပေါ်ရှိ နာရီခလုတ်: လအလိုက် + ဝန်ထမ်း/အဖွဲ့ ရှာ) · ပြီးသူအားလုံးကို <strong>ဒေတာဘေ့စ်သို့ သိမ်းပြီးပါပြီ</strong> ကတ်မှ ရွေးနိုင်</li>
            <li><strong>ပြီးဆုံးသွားသော အလုပ်မှတ်တမ်း</strong> popup: ဝန်ထမ်းမီနူးကဲ့သို့ ကတ်များ (အဆင့်မပြ) · ကတ်ခြစ်ပါက အောက်ခြေတွင် ရွေးချယ်မှုဘား ပေါ်လာသည် (ဒေါင်းလုဒ် / Export / ပြင်ဆင်) · အနီ "အလုပ်ထွက်ကြောင်း အကြောင်းကြားပြီး" / အဝါ "လက်ရှိ အခြားအလုပ်ရှင်ထံတွင်" = ဤအလုပ်ရှင်ထံ မရှိတော့ပါ၊ အကျဉ်းချုပ်/ဒေါင်းလုဒ် မလုပ်မီ စစ်ဆေးပါ</li>
            <li>အလုပ်ရှင် အားလုံးရွေး → <strong>အားလုံး / ပြီးသူများသာ / မပြီးသေးသူများသာ</strong></li>
            <li>ဝန်ထမ်းကတ်ပေါ်ရှိ <strong>အဖွဲ့စီမံ</strong> (tab နှင့် အလုပ်ရှင်အလိုက်)</li>
            <li>ပြီးဆုံးသော ဝန်ထမ်းများ <strong>အဖွဲ့အမည် မပြောင်း</strong> — အမည်ပြောင်း/ဖျက်/အဖွဲ့ပြောင်းခြင်းသည် မပြီးသေးသူများကိုသာ သက်ရောက်</li>
            <li>ချိန်းဆိုမှုနှင့် လျှောက်လွှာနံပါတ်ကို tab အလိုက် သိမ်း</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">STEP 8</div>
    <h2 class="slide-title">Super Admin ကိရိယာများ</h2>

    <div class="slide-instructions">
        <ol>
            <li><strong>Tab အမှတ်အသား ခလုတ်</strong>: ကြိုတင်ပြင်ဆင်ထားသော tab ၏ "ဆုံးဖြတ်ချက်အုပ်စုတွင်…" အမှတ်အသား ဝှက်</li>
            <li><strong>ပူးတွဲဖိုင်ရွှေ့</strong>: ရွေးထားသူများ၏ PDF လဲလှယ် / ရွှေ့ / ပေါင်း</li>
            <li><strong>Tab ဖျက်ခြင်း</strong>: ဘေလ်ရှိသော အလုပ်များ ကျန်ရှိ၊ ငွေကြေးမီနူးတွင် ဆက်စီမံနိုင်</li>
        </ol>
    </div>
</section>

<section class="training-slide">
    <div class="slide-number">FAQ</div>
    <h2 class="slide-title">မေးလေ့ရှိသော မေးခွန်းများ</h2>

    <dl class="slide-faq">
        <dt>မေး: ဝန်ထမ်းတစ်ဦး သက်တမ်းကုန်သွားပြီ၊ သက်တမ်းတိုးနိုင်ပါသေးသလား?</dt>
        <dd>ဖြေ: ဆုံးဖြတ်ချက်၏ အခြေအနေများပေါ် မူတည်သည် — အချို့ ဆုံးဖြတ်ချက်များသည် နောက်ပြန်ရေတွက်၍ သက်တမ်းတိုးခွင့် ပြုသည်၊ ဦးစွာ ဝန်ကြီးဌာန စည်းမျဉ်းကို စစ်ဆေးပါ</dd>

        <dt>မေး: ဤဝန်ထမ်းကို ဘာကြောင့် သက်တမ်းတိုး၍ မရသနည်း?</dt>
        <dd>ဖြေ: ဝန်ထမ်း၏ အခြေအနေသည် "Active" ဟုတ်/မဟုတ် စစ်ဆေးပါ (ရပ်စဲ/စာချုပ်ကုန်ဆုံးခြင်း မဟုတ်ပါ)</dd>

        <dt>မေး: သက်တမ်းကုန်ရက် အပ်ဒိတ်လုပ်ပြီးနောက် ဝန်ထမ်းတစ်ဦး ပျောက်သွားသည်?</dt>
        <dd>ဖြေ: ဤသို့ မဖြစ်သင့်ပါ — စနစ်သည် "ထည့်ရန်သာ" ဖြစ်ပြီး မည်သူကိုမှ အလိုအလျောက် မဖယ်ရှားပါ (ယခင်က bug ရှိခဲ့သော်လည်း ပြင်ဆင်ပြီးဖြစ်သည်)</dd>
    </dl>
</section>
