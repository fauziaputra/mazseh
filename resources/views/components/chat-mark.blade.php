@props(['pettable' => false])

<svg {{ $attributes->merge(['class' => 'chat-mark']) }} viewBox="0 0 512 512" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <g class="mark-robot">
        <path d="M40 272v-17C40 170 120 105 222 96M285 96c105 9 182 74 182 159v17"/>
        <g class="mark-antenna">
            <circle cx="254" cy="88" r="30"/>
            <path d="M254 118v44"/>
        </g>
        <path d="M75 276H45C20 276 8 300 8 325s12 48 37 48h30M432 276h30c25 0 37 24 37 49s-12 48-37 48h-30"/>
        <path d="M237 463h-80a82 82 0 0 1-82-82V274a112 112 0 0 1 112-112h133a112 112 0 0 1 112 112v107a82 82 0 0 1-82 82h-79"/>
        <g class="mark-visor">
            <path d="M237 244h-77a43 43 0 0 0-43 43v77a43 43 0 0 0 43 43h187a43 43 0 0 0 43-43v-77a43 43 0 0 0-43-43h-76"/>
            <g class="mark-look">
                <g class="mark-eyes">
                    <circle cx="191" cy="307" r="23.5"/>
                    <circle cx="318" cy="307" r="23.5"/>
                </g>
                <path class="mark-happy" d="M165 317q26-36 52 0M292 317q26-36 52 0"/>
            </g>
            @if($pettable)
                <path class="mark-blush" d="M152 358h14M342 358h14"/>
            @endif
            <path class="mark-mouth" d="M232 360q22 20 44 0"/>
        </g>
        <g class="mark-bubble">
            <path class="mark-bubble-shape" d="M400 48h30a75.5 75.5 0 0 1 0 151h-46l-32 12v-30c-17-13-27-34-27-57.5A75.5 75.5 0 0 1 400 48Z"/>
            <path class="mark-lines" d="M376 104h66M376 139h88"/>
            <path class="mark-close" d="m387 95 56 56m0-56-56 56"/>
            @if($pettable)
                <path class="mark-heart" d="M415 164c-24-18-40-32-40-50 0-24 30-30 40-8 10-22 40-16 40 8 0 18-16 32-40 50Z"/>
            @endif
        </g>
    </g>
    @if($pettable)
        <g class="mark-hand">
            <g transform="translate(140 34) rotate(125) scale(-9.5 9.5) translate(-12 -12)">
                <path class="mark-hand-fill" d="M6 14V6a2 2 0 0 1 4-1V4a2 2 0 0 1 4 0v2a2 2 0 0 1 4 0v2a2 2 0 0 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15Z"/>
                <path d="M18 11V6a2 2 0 0 0-4 0m0 4V4a2 2 0 0 0-4 0v2m0 4.5V6a2 2 0 0 0-4 0v8m12-6a2 2 0 1 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"/>
            </g>
        </g>
    @endif
</svg>
