#version 450

/*
 * IMAGE: the image at the point, 0 to 1 across it, times the colour and the opacity. Past its edge it
 * is read as its sampler says. A target that was drawn into bottom-up is read with its rows turned over.
 */

layout(std140, set = 0, binding = 0) uniform Paint {
    vec4 viewport;
    vec4 paint_x;
    vec4 paint_y;
    vec4 color;
    vec4 points;
    vec4 params;
    uvec4 counts;
    vec4 stop_colors[16];
    vec4 stop_offsets[4];
} paint;

layout(set = 0, binding = 1) uniform sampler2D image;

layout(location = 0) in vec2 v_paint;
layout(location = 0) out vec4 out_color;

void main() {
    vec2 at = (paint.counts.y == 1u) ? vec2(v_paint.x, 1.0 - v_paint.y) : v_paint;

    out_color = texture(image, at) * paint.color * paint.params.z;
}
