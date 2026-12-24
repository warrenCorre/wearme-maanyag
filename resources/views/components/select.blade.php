{{--
    A dropdown in the store's look (styles in app.css). It is a real select field: pass id, name, required and
    classes as usual, and the options as the slot. The button shows the chosen option and shortens a long one;
    browsers that cannot style dropdowns ignore it and show their usual list.
--}}
<select {{ $attributes }}>
    <button type="button"><selectedcontent></selectedcontent></button>
    {{ $slot }}
</select>
